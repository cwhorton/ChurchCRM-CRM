<?php

namespace ChurchCRM\Service;

use ChurchCRM\model\ChurchCRM\Note;
use ChurchCRM\model\ChurchCRM\NoteQuery;
use ChurchCRM\model\ChurchCRM\Person;
use ChurchCRM\model\ChurchCRM\PersonQuery;
use DateTime;
use DateTimeInterface;
use InvalidArgumentException;
use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Who the church directories list. Every directory, printed or in the Member Portal, passes the
 * people it would show through listed(), so a person's own directory choice holds in all of them
 * and no directory setting can override it.
 *
 * A choice is changed with choose(), by the person or by staff on their behalf; each change
 * leaves a `directory` note on the person naming the new state.
 */
final class DirectoryListingService
{
    public const NOTE_TYPE = 'directory';

    /** @var array<int, array{optOut: bool}> person id => that person's directory choice */
    private array $choices = [];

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

        return $this->withRecordPolicy(array_values(array_filter(
            $people,
            fn (Person $person): bool => !$this->choices[(int) $person->getId()]['optOut']
        )));
    }

    /**
     * The person's current choice.
     *
     * @return array{listed: bool}
     */
    public static function choiceOf(Person $person): array
    {
        return ['listed' => !$person->getDirectoryOptOut()];
    }

    /**
     * Save a new choice and note it on the person, entered by `$enteredBy`. `$noteFormat` is a
     * sprintf format whose `%s` receives describe() of the new choice. Nothing is saved or noted
     * when the choice is unchanged.
     *
     * @param array<string, mixed> $input `listed` (bool)
     *
     * @throws InvalidArgumentException when the input is malformed
     *
     * @return array{choice: array{listed: bool}, changed: bool}
     */
    public static function choose(Person $person, array $input, int $enteredBy, string $noteFormat): array
    {
        $unknown = array_diff(array_keys($input), ['listed']);
        if ($unknown !== []) {
            throw new InvalidArgumentException(sprintf(gettext('Unknown directory setting: %s'), implode(', ', $unknown)));
        }
        if (!is_bool($input['listed'] ?? null)) {
            throw new InvalidArgumentException(gettext('Send listed as true or false.'));
        }

        $current = self::choiceOf($person);
        $choice = ['listed' => $input['listed']];
        if ($choice === $current) {
            return ['choice' => $current, 'changed' => false];
        }

        $person->setDirectoryOptOut(!$choice['listed']);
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
     * The choice in words, e.g. "Listed" or "Not listed".
     *
     * @param array{listed: bool} $choice
     */
    public static function describe(array $choice): string
    {
        return $choice['listed'] ? gettext('Listed') : gettext('Not listed');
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
                ->select(['Id', 'DirectoryOptOut'])
                ->find();
            foreach ($rows as $row) {
                $this->choices[(int) $row['Id']] = ['optOut' => (bool) $row['DirectoryOptOut']];
            }
        }
    }
}
