<?php

use ChurchCRM\Utils\InputUtils;

/*
 * The person page's Directory Listing dialog, opened from the Actions menu by staff with Edit
 * Records: whether the person is listed in the church directories and which details show.
 *
 * Variables: $directoryListing (listed, show, summary, weddingApplies, selfOptOutDate,
 * selfOptOutDateText, csrfToken), $iPersonID.
 * Behaviour: webpack/people/person-directory-listing.ts.
 */
if ($directoryListing['csrfToken'] === null) {
    return;
}
$directoryFields = [
    'address' => gettext('Address'),
    'phone' => gettext('Phone numbers'),
    'email' => gettext('Email addresses'),
    'birthday' => gettext('Birthday'),
];
if ($directoryListing['weddingApplies']) {
    $directoryFields['wedding'] = gettext('Wedding date');
}
?>
<div class="modal fade" id="person-directory-modal" tabindex="-1" aria-labelledby="person-directory-modal-title" aria-hidden="true"
     data-person-id="<?= (int) $iPersonID ?>"
     data-csrf-token="<?= InputUtils::escapeAttribute((string) $directoryListing['csrfToken']) ?>">
    <div class="modal-dialog">
        <form class="modal-content" id="person-directory-form" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="person-directory-modal-title"><i class="fa-solid fa-address-book me-2"></i><?= gettext('Directory Listing') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= gettext('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">
                    <?= gettext('Now:') ?>
                    <span id="person-directory-status"
                          class="badge <?= $directoryListing['listed'] ? 'bg-green-lt text-green' : 'bg-secondary-lt text-secondary' ?>"
                          data-listed="<?= $directoryListing['listed'] ? '1' : '0' ?>"><?= InputUtils::escapeHTML($directoryListing['summary']) ?></span>
                </p>
                <?php if ($directoryListing['selfOptOutDate'] !== '') : ?>
                <div class="alert alert-warning" id="person-directory-self-opt-out">
                    <?= sprintf(
                        InputUtils::escapeHTML(gettext('This person chose on %s not to be listed. List them again only if they asked you to.')),
                        '<time datetime="' . InputUtils::escapeAttribute($directoryListing['selfOptOutDate']) . '" data-format="longdate">' . InputUtils::escapeHTML($directoryListing['selfOptOutDateText']) . '</time>'
                    ) ?>
                </div>
                <?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="person-directory-listed" name="listed"<?= $directoryListing['listed'] ? ' checked' : '' ?>>
                    <label class="form-check-label" for="person-directory-listed"><?= gettext('List in the church directory (printed and in the Member Portal)') ?></label>
                </div>
                <fieldset class="mt-3">
                    <legend class="form-label mb-1"><?= gettext('Show in the directory') ?></legend>
                    <?php foreach ($directoryFields as $directoryField => $directoryLabel) : ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="person-directory-show-<?= $directoryField ?>" name="show-<?= $directoryField ?>"<?= $directoryListing['show'][$directoryField] ? ' checked' : '' ?>>
                        <label class="form-check-label" for="person-directory-show-<?= $directoryField ?>"><?= $directoryLabel ?></label>
                    </div>
                    <?php endforeach; ?>
                    <div class="form-text"><?= gettext('Hiding the address or phone also hides the home address and phone the household shares.') ?></div>
                    <?php if ($directoryListing['weddingApplies']) : ?>
                    <div class="form-text" id="person-directory-wedding-hint"><?= gettext('The wedding date is the family\'s. It is hidden when the head of household or the spouse hides it.') ?></div>
                    <?php endif; ?>
                </fieldset>
                <div class="form-text mt-3"><?= gettext('The change is noted on the person\'s timeline.') ?></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal"><?= gettext('Cancel') ?></button>
                <button type="submit" class="btn btn-primary" id="person-directory-save"><?= gettext('Save') ?></button>
            </div>
        </form>
    </div>
</div>
