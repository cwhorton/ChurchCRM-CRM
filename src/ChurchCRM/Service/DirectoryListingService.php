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
 * A listed person chooses which details show: address, phones, emails and birthday (personShows()).
 * The address and home phone a household shares are hidden when any living member hides theirs,
 * and the family's wedding date when its head of household or spouse hides it (householdShows()).
 *
 * A choice is changed with choose(), by the person or by staff on their behalf; each change
 * leaves a `directory` note on the person naming the new state.
 *
 * @phpstan-type Choice array{listed: bool, show: array{address: bool, phone: bool, email: bool, birthday: bool, wedding: bool}}
 */
final class DirectoryListingService
{
    public const NOTE_TYPE = 'directory';

    /**
     * The details a directory shows unless the person hides them, with the column that stores the
     * hiding: address, every phone, every email, the birthday, and the family's wedding date, which
     * only a head of household or spouse decides.
     */
    public const FIELDS = [
        'address' => 'DirectoryHideAddress',
        'phone' => 'DirectoryHidePhone',
        'email' => 'DirectoryHideEmail',
        'birthday' => 'DirectoryHideBirthday',
        'wedding' => 'DirectoryHideWedding',
    ];

    /** @var array<int, array{optOut: bool, hide: array<string, bool>}> person id => that person's directory choice */
    private array $choices = [];

    /** @var array<int, array{hide: array{address: bool, phone: bool, wedding: bool}, anyOptOut: bool, adults: int, adultsOptedOut: int}> family id => what its living members chose together */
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

    /** Whether a listed person's address, phones, emails or birthday may show. */
    public function personShows(Person $person, string $field): bool
    {
        $this->load([$person]);

        return !$this->choices[(int) $person->getId()]['hide'][$field];
    }

    /**
     * Whether a household's shared address or home phone may show, hidden when any living member
     * hides theirs; or its wedding date, hidden when a living head of household or spouse hides it.
     */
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
        $show = [];
        foreach (self::FIELDS as $field => $column) {
            $show[$field] = !$person->getByName($column);
        }

        return ['listed' => !$person->getDirectoryOptOut(), 'show' => $show];
    }

    /**
     * The choice as the directory forms and APIs show it: the choice, its summary, and whether the
     * person decides about the family's wedding date.
     *
     * @param Choice|null $choice the person's saved choice when null
     *
     * @return array{listed: bool, show: array<string, bool>, summary: string, weddingApplies: bool}
     */
    public static function present(Person $person, ?array $choice = null): array
    {
        $choice ??= self::choiceOf($person);

        return $choice + ['summary' => self::describe($choice), 'weddingApplies' => self::weddingApplies($person)];
    }

    /** Whether the person is a head of household or spouse, who decides whether the family's wedding date shows. */
    public static function weddingApplies(Person $person): bool
    {
        return (int) $person->getFamId() > 0 && FamilyAdultRule::isAdult($person);
    }

    /**
     * Save a new choice and note it on the person, entered by `$enteredBy`. `$noteFormat` is a
     * sprintf format whose `%s` receives describe() of the new choice. Nothing is saved or noted
     * when the choice is unchanged.
     *
     * @param array<string, mixed> $input `listed` (bool) and optionally `show`: address, phone, email, birthday,
     *                                    wedding (bool each); a detail left out of `show` keeps its current setting
     *
     * @throws InvalidArgumentException when the input is malformed, or hides the wedding date for someone
     *                                  who is not a head of household or spouse
     *
     * @return array{choice: Choice, changed: bool}
     */
    public static function choose(Person $person, array $input, int $enteredBy, string $noteFormat): array
    {
        $show = self::validated($input);
        if (($show['wedding'] ?? true) === false && !self::weddingApplies($person)) {
            throw new InvalidArgumentException(gettext('Only a head of household or spouse can hide the wedding date.'));
        }

        $current = self::choiceOf($person);
        $choice = ['listed' => $input['listed'], 'show' => array_merge($current['show'], $show)];
        if ($choice === $current) {
            return ['choice' => $current, 'changed' => false];
        }

        $person->setDirectoryOptOut(!$choice['listed']);
        foreach (self::FIELDS as $field => $column) {
            $person->setByName($column, !$choice['show'][$field]);
        }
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
     * The `show` settings of a request, after checking its shape.
     *
     * @param array<string, mixed> $input
     *
     * @throws InvalidArgumentException when the input is malformed
     *
     * @return array<string, bool>
     */
    public static function validated(array $input): array
    {
        $unknown = array_diff(array_keys($input), ['listed', 'show']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(gettext('Unknown directory setting: %s'), implode(', ', $unknown)));
        }
        if (!is_bool($input['listed'] ?? null)) {
            throw new InvalidArgumentException(gettext('Send listed as true or false.'));
        }
        $show = $input['show'] ?? [];
        if (!is_array($show) || ($show !== [] && array_is_list($show))) {
            throw new InvalidArgumentException(gettext('Send show as an object of address, phone, email, birthday and wedding.'));
        }
        $unknown = array_diff(array_keys($show), array_keys(self::FIELDS));
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(gettext('Unknown directory setting: %s'), implode(', ', $unknown)));
        }
        if (array_any($show, static fn (mixed $value): bool => !is_bool($value))) {
            throw new InvalidArgumentException(gettext('Send each show setting as true or false.'));
        }

        return $show;
    }

    /**
     * The choice in words, e.g. "Listed", "Not listed" or "Listed; hides address, birthday".
     *
     * @param Choice $choice
     */
    public static function describe(array $choice): string
    {
        $state = $choice['listed'] ? gettext('Listed') : gettext('Not listed');
        $labels = ['address' => gettext('address'), 'phone' => gettext('phone'), 'email' => gettext('email'), 'birthday' => gettext('birthday'), 'wedding' => gettext('wedding date')];
        $hidden = array_values(array_intersect_key($labels, array_filter($choice['show'], static fn (bool $shows): bool => !$shows)));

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
                ->select(['Id', 'DirectoryOptOut', ...array_values(self::FIELDS)])
                ->find();
            foreach ($rows as $row) {
                $this->choices[(int) $row['Id']] = [
                    'optOut' => (bool) $row['DirectoryOptOut'],
                    'hide' => array_map(static fn (string $column): bool => (bool) $row[$column], self::FIELDS),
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
                $this->households[$familyId] = ['hide' => ['address' => false, 'phone' => false, 'wedding' => false], 'anyOptOut' => false, 'adults' => 0, 'adultsOptedOut' => 0];
            }
            $rows = PersonQuery::create()
                ->filterByFamId($chunk, Criteria::IN)
                ->filterByDateDeceased(null, Criteria::ISNULL)
                ->select(['FamId', 'FmrId', 'BirthYear', 'BirthMonth', 'BirthDay', 'DirectoryOptOut', 'DirectoryHideAddress', 'DirectoryHidePhone', 'DirectoryHideWedding'])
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
                    $household['hide']['wedding'] = $household['hide']['wedding'] || (bool) $row['DirectoryHideWedding'];
                }
                unset($household);
            }
        }
    }
}
