<?php

namespace ChurchCRM\Service;

use ChurchCRM\model\ChurchCRM\Note;
use ChurchCRM\model\ChurchCRM\NoteQuery;
use ChurchCRM\model\ChurchCRM\Person;
use ChurchCRM\model\ChurchCRM\PersonQuery;
use ChurchCRM\Portal\Permissions\Rules\FamilyAdultRule;
use DateTime;
use DateTimeInterface;
use InvalidArgumentException;
use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Who the church directories list. Every directory, printed or in the Member Portal, passes the
 * people it would show through listed(), so a person's own directory choice holds in all of them
 * and no directory setting can override it.
 *
 * Children follow their adults: when every adult of a family asked to be left out, so are its
 * children. A family's photo and anniversary show only while none of its living members asked to
 * be left out (sharesFamilyItems()).
 *
 * A listed person may still hide their address, phones or emails (personShows()). The address and
 * home phone a household shares are hidden when any living member hides theirs (householdShows()).
 *
 * A choice is changed with choose(), by the person or by staff on their behalf; each change
 * leaves a `directory` note on the person naming the new state.
 *
 * @phpstan-type Choice array{listed: bool, hide: array{address: bool, phone: bool, email: bool}}
 */
final class DirectoryListingService
{
    public const NOTE_TYPE = 'directory';

    /** The details a person may hide: address, every phone, every email. */
    public const FIELDS = ['address', 'phone', 'email'];

    /** The details a household shares. */
    public const HOUSEHOLD_FIELDS = ['address', 'phone'];

    /** @var array<int, array{optOut: bool, hide: array<string, bool>}> person id => that person's directory choice */
    private array $choices = [];

    /** @var array<int, array{hide: array<string, bool>, anyOptOut: bool, adults: int, adultsOptedOut: int}> family id => what its living members chose together */
    private array $households = [];

    /**
     * The people a directory may show, in the order given.
     *
     * @param Person[] $people
     *
     * @return list<Person>
     */
    public function listed(array $people): array
    {
        $this->load($people);
        $this->loadHouseholds(array_map(static fn (Person $person): int => (int) $person->getFamId(), $people));

        return $this->withRecordPolicy(array_values(array_filter(
            $people,
            fn (Person $person): bool => !$this->choices[(int) $person->getId()]['optOut'] && !$this->followsAdultsOut($person)
        )));
    }

    /** Whether a listed person's address, phones or emails may show. */
    public function personShows(Person $person, string $field): bool
    {
        $this->load([$person]);

        return !$this->choices[(int) $person->getId()]['hide'][$field];
    }

    /** Whether a household's shared address or home phone may show: hidden when any living member hides theirs. */
    public function householdShows(int $familyId, string $field): bool
    {
        $this->loadHouseholds([$familyId]);

        return !($this->households[$familyId]['hide'][$field] ?? false);
    }

    /** Whether the family photo and anniversary may show: only while no living member asked to be left out. */
    public function sharesFamilyItems(int $familyId): bool
    {
        $this->loadHouseholds([$familyId]);

        return !($this->households[$familyId]['anyOptOut'] ?? false);
    }

    /** A child, or anyone else not an adult, of a family whose adults all asked to be left out. */
    private function followsAdultsOut(Person $person): bool
    {
        $household = $this->households[(int) $person->getFamId()] ?? null;
        if ($household === null || $household['adults'] === 0 || $household['adultsOptedOut'] < $household['adults']) {
            return false;
        }

        return !FamilyAdultRule::isAdultBy((int) $person->getFmrId(), (int) $person->getBirthYear(), (int) $person->getBirthMonth(), (int) $person->getBirthDay());
    }

    /**
     * The person's current choice.
     *
     * @return Choice
     */
    public static function choiceOf(Person $person): array
    {
        return [
            'listed' => !$person->getDirectoryOptOut(),
            'hide' => [
                'address' => (bool) $person->getDirectoryHideAddress(),
                'phone' => (bool) $person->getDirectoryHidePhone(),
                'email' => (bool) $person->getDirectoryHideEmail(),
            ],
        ];
    }

    /**
     * Save a new choice and note it on the person, entered by `$enteredBy`. `$noteFormat` is a
     * sprintf format whose `%s` receives describe() of the new choice. Nothing is saved or noted
     * when the choice is unchanged.
     *
     * @param array<string, mixed> $input `listed` (bool) and optionally `hide`: address, phone, email (bool each);
     *                                    a detail left out of `hide` keeps its current setting
     *
     * @throws InvalidArgumentException when the input is malformed
     *
     * @return array{choice: Choice, changed: bool}
     */
    public static function choose(Person $person, array $input, int $enteredBy, string $noteFormat): array
    {
        $unknown = array_diff(array_keys($input), ['listed', 'hide']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(gettext('Unknown directory setting: %s'), implode(', ', $unknown)));
        }
        if (!is_bool($input['listed'] ?? null)) {
            throw new InvalidArgumentException(gettext('Send listed as true or false.'));
        }
        $hide = $input['hide'] ?? [];
        if (!is_array($hide) || ($hide !== [] && array_is_list($hide))) {
            throw new InvalidArgumentException(gettext('Send hide as an object of address, phone and email.'));
        }
        $unknown = array_diff(array_keys($hide), self::FIELDS);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(gettext('Unknown directory setting: %s'), implode(', ', $unknown)));
        }
        if (array_any($hide, static fn (mixed $value): bool => !is_bool($value))) {
            throw new InvalidArgumentException(gettext('Send each hide setting as true or false.'));
        }

        $current = self::choiceOf($person);
        $choice = ['listed' => $input['listed'], 'hide' => array_merge($current['hide'], $hide)];
        if ($choice === $current) {
            return ['choice' => $current, 'changed' => false];
        }

        $person->setDirectoryOptOut(!$choice['listed']);
        $person->setDirectoryHideAddress($choice['hide']['address']);
        $person->setDirectoryHidePhone($choice['hide']['phone']);
        $person->setDirectoryHideEmail($choice['hide']['email']);
        $person->setDateLastEdited(new DateTime());
        $person->setEditedBy($enteredBy);
        $person->saveWithoutUpdateNote();

        $note = new Note();
        $note->setPerId((int) $person->getId());
        $note->setType(self::NOTE_TYPE);
        $note->setEntered($enteredBy);
        $note->setText(sprintf($noteFormat, self::describe($choice)));
        $note->save();

        return ['choice' => $choice, 'changed' => true];
    }

    /**
     * The choice in words, e.g. "Listed", "Not listed" or "Listed; hides address, phone".
     *
     * @param Choice $choice
     */
    public static function describe(array $choice): string
    {
        $state = $choice['listed'] ? gettext('Listed') : gettext('Not listed');
        $labels = ['address' => gettext('address'), 'phone' => gettext('phone'), 'email' => gettext('email')];
        $hidden = array_values(array_intersect_key($labels, array_filter($choice['hide'])));

        return $hidden === [] ? $state : sprintf(gettext('%s; hides %s'), $state, implode(', ', $hidden));
    }

    /**
     * When the person last chose for themselves not to be listed, or null when they are listed
     * or the last change was made by somebody else.
     */
    public static function selfOptOutDate(Person $person): ?DateTimeInterface
    {
        if (self::choiceOf($person)['listed']) {
            return null;
        }
        $note = NoteQuery::create()
            ->filterByPerId((int) $person->getId())
            ->filterByType(self::NOTE_TYPE)
            ->orderByDateEntered(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->findOne();
        if ($note === null || (int) $note->getEnteredBy() !== (int) $person->getId()) {
            return null;
        }

        return $note->getDateEntered();
    }

    /** How many living people asked to be left out of the directories. */
    public static function optedOutCount(): int
    {
        return PersonQuery::create()
            ->filterByDirectoryOptOut(true)
            ->filterByDateDeceased(null, Criteria::ISNULL)
            ->count();
    }

    /**
     * #10656's protected-household record policy applies here once it lands, for every directory.
     *
     * @param list<Person> $people
     *
     * @return list<Person>
     */
    private function withRecordPolicy(array $people): array
    {
        return $people;
    }

    /**
     * The directory columns are lazy-loaded, so they are read for the whole batch in one query.
     *
     * @param Person[] $people
     */
    private function load(array $people): void
    {
        $missing = [];
        foreach ($people as $person) {
            if (!isset($this->choices[(int) $person->getId()])) {
                $missing[] = (int) $person->getId();
            }
        }

        foreach (array_chunk($missing, 1000) as $chunk) {
            $rows = PersonQuery::create()
                ->filterById($chunk, Criteria::IN)
                ->select(['Id', 'DirectoryOptOut', 'DirectoryHideAddress', 'DirectoryHidePhone', 'DirectoryHideEmail'])
                ->find();
            foreach ($rows as $row) {
                $this->choices[(int) $row['Id']] = [
                    'optOut' => (bool) $row['DirectoryOptOut'],
                    'hide' => [
                        'address' => (bool) $row['DirectoryHideAddress'],
                        'phone' => (bool) $row['DirectoryHidePhone'],
                        'email' => (bool) $row['DirectoryHideEmail'],
                    ],
                ];
            }
        }
    }

    /**
     * What each family's living members hide together, listed or not, for every family not yet read.
     *
     * @param int[] $familyIds
     */
    private function loadHouseholds(array $familyIds): void
    {
        $missing = array_values(array_diff(array_unique(array_filter($familyIds)), array_keys($this->households)));
        foreach (array_chunk($missing, 1000) as $chunk) {
            foreach ($chunk as $familyId) {
                $this->households[$familyId] = ['hide' => ['address' => false, 'phone' => false], 'anyOptOut' => false, 'adults' => 0, 'adultsOptedOut' => 0];
            }
            $rows = PersonQuery::create()
                ->filterByFamId($chunk, Criteria::IN)
                ->filterByDateDeceased(null, Criteria::ISNULL)
                ->select(['FamId', 'FmrId', 'BirthYear', 'BirthMonth', 'BirthDay', 'DirectoryOptOut', 'DirectoryHideAddress', 'DirectoryHidePhone'])
                ->find();
            foreach ($rows as $row) {
                $household = &$this->households[(int) $row['FamId']];
                $optOut = (bool) $row['DirectoryOptOut'];
                $household['hide']['address'] = $household['hide']['address'] || (bool) $row['DirectoryHideAddress'];
                $household['hide']['phone'] = $household['hide']['phone'] || (bool) $row['DirectoryHidePhone'];
                $household['anyOptOut'] = $household['anyOptOut'] || $optOut;
                if (FamilyAdultRule::isAdultBy((int) $row['FmrId'], (int) $row['BirthYear'], (int) $row['BirthMonth'], (int) $row['BirthDay'])) {
                    $household['adults']++;
                    $household['adultsOptedOut'] += $optOut ? 1 : 0;
                }
                unset($household);
            }
        }
    }
}
