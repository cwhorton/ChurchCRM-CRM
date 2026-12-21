<?php

namespace ChurchCRM\Service;

use ChurchCRM\model\ChurchCRM\Person;
use ChurchCRM\model\ChurchCRM\PersonQuery;
use Propel\Runtime\ActiveQuery\Criteria;

/**
 * Who the church directories list. Every directory, printed or in the Member Portal, passes the
 * people it would show through listed(), so a person's own directory choice holds in all of them
 * and no directory setting can override it.
 */
final class DirectoryListingService
{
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
