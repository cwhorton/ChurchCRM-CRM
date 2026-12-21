<?php

/**
 * DirectoryListingService: the choice in words, the request shape, and who decides about the wedding date.
 */

declare(strict_types=1);

use ChurchCRM\dto\SystemConfig;
use ChurchCRM\dto\SystemURLs;
use ChurchCRM\model\ChurchCRM\Family;
use ChurchCRM\model\ChurchCRM\Person;
use ChurchCRM\Service\DirectoryListingService;
use Tester\Assert;

require dirname(__DIR__, 2) . '/bootstrap.php';

SystemURLs::init('', [], APP_ROOT);
SystemConfig::init();

/** A person in an approved family, so the adult rule needs no database. */
final class DirectoryListingTestPerson extends Person
{
    public function getFamily(?\Propel\Runtime\Connection\ConnectionInterface $con = null)
    {
        return (int) $this->getFamId() > 0 ? new Family() : null;
    }
}

$person = static function (int $familyId, int $roleId, int $birthYear = 0): Person {
    $person = new DirectoryListingTestPerson();
    $person->setFamId($familyId);
    $person->setFmrId($roleId);
    $person->setBirthYear($birthYear);

    return $person;
};

$everything = ['address' => true, 'phone' => true, 'email' => true, 'birthday' => true, 'wedding' => true];

Assert::same('Listed', DirectoryListingService::describe(['listed' => true, 'show' => $everything]));
Assert::same('Not listed', DirectoryListingService::describe(['listed' => false, 'show' => $everything]));
Assert::same(
    'Listed; hides phone, birthday, wedding date',
    DirectoryListingService::describe(['listed' => true, 'show' => ['wedding' => false, 'birthday' => false, 'phone' => false] + $everything]),
    'hidden details are named in field order'
);

Assert::same([], DirectoryListingService::validated(['listed' => true]), 'show is optional');
Assert::same(['birthday' => false, 'wedding' => true], DirectoryListingService::validated(['listed' => false, 'show' => ['birthday' => false, 'wedding' => true]]));

foreach ([
    'no listed value' => [],
    'listed that is not a boolean' => ['listed' => 1],
    'the old hide object' => ['listed' => true, 'hide' => ['email' => true]],
    'show that is a list' => ['listed' => true, 'show' => ['address']],
    'show that is a string' => ['listed' => true, 'show' => 'address'],
    'an unknown field' => ['listed' => true, 'show' => ['photo' => false]],
    'a value that is not a boolean' => ['listed' => true, 'show' => ['birthday' => 'no']],
] as $input) {
    Assert::exception(static fn () => DirectoryListingService::validated($input), InvalidArgumentException::class);
}

// sDirRoleHead = 1, sDirRoleSpouse = 2 by default; 3 is a child.
Assert::true(DirectoryListingService::weddingApplies($person(7, 1)), 'a head of household decides about the wedding date');
Assert::true(DirectoryListingService::weddingApplies($person(7, 2, 1980)), 'so does an adult spouse');
Assert::false(DirectoryListingService::weddingApplies($person(7, 3, 2012)), 'a child does not');
Assert::false(DirectoryListingService::weddingApplies($person(7, 2, (int) date('Y') - 10)), 'a spouse under 18 does not');
Assert::false(DirectoryListingService::weddingApplies($person(0, 1)), 'someone without a family does not');

Assert::exception(
    static fn () => DirectoryListingService::choose($person(7, 3, 2012), ['listed' => true, 'show' => ['wedding' => false]], 1, '%s'),
    InvalidArgumentException::class,
    'Only a head of household or spouse can hide the wedding date.'
);
