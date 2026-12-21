<?php

use ChurchCRM\Utils\InputUtils;

/*
 * The person page's Directory row: whether the person is listed in the church directories,
 * and for staff with Edit Records a dialog to change it on the person's behalf.
 *
 * Variables: $directoryListing (choice, summary, selfOptOutDate, csrfToken), $iPersonID.
 * Behaviour: webpack/people/person-directory-listing.ts.
 */
$directoryListed = $directoryListing['choice']['listed'];
?>
<div class="card mb-3" id="person-directory-card"
     data-person-id="<?= (int) $iPersonID ?>"
     data-csrf-token="<?= InputUtils::escapeAttribute((string) $directoryListing['csrfToken']) ?>">
    <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
        <span class="fw-bold"><i class="fa-solid fa-address-book me-1 text-body-secondary"></i><?= gettext('Directory') ?></span>
        <span id="person-directory-status"
              class="badge <?= $directoryListed ? 'bg-green-lt text-green' : 'bg-secondary-lt text-secondary' ?>"
              data-listed="<?= $directoryListed ? '1' : '0' ?>"><?= InputUtils::escapeHTML($directoryListing['summary']) ?></span>
        <?php if ($directoryListing['csrfToken'] !== null) : ?>
        <button type="button" class="btn btn-sm btn-outline-primary ms-auto d-print-none" id="person-directory-edit"
                data-bs-toggle="modal" data-bs-target="#person-directory-modal">
            <i class="fa-solid fa-pen me-1"></i><?= gettext('Edit') ?>
        </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($directoryListing['csrfToken'] !== null) : ?>
<div class="modal fade" id="person-directory-modal" tabindex="-1" aria-labelledby="person-directory-modal-title" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="person-directory-form" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="person-directory-modal-title"><i class="fa-solid fa-address-book me-2"></i><?= gettext('Directory') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= gettext('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <?php if ($directoryListing['selfOptOutDate'] !== '') : ?>
                <div class="alert alert-warning" id="person-directory-self-opt-out">
                    <?= InputUtils::escapeHTML(sprintf(gettext('This person chose on %s not to be listed. List them again only if they asked you to.'), $directoryListing['selfOptOutDate'])) ?>
                </div>
                <?php endif; ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="person-directory-listed" name="listed"<?= $directoryListed ? ' checked' : '' ?>>
                    <label class="form-check-label" for="person-directory-listed"><?= gettext('List in the church directory (printed and in the Member Portal)') ?></label>
                </div>
                <fieldset class="mt-3">
                    <legend class="form-label mb-1"><?= gettext('Leave out of the directory') ?></legend>
                    <?php foreach (['address' => gettext('Address'), 'phone' => gettext('Phone numbers'), 'email' => gettext('Email addresses')] as $directoryField => $directoryLabel) : ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="person-directory-hide-<?= $directoryField ?>" name="hide-<?= $directoryField ?>"<?= $directoryListing['choice']['hide'][$directoryField] ? ' checked' : '' ?>>
                        <label class="form-check-label" for="person-directory-hide-<?= $directoryField ?>"><?= $directoryLabel ?></label>
                    </div>
                    <?php endforeach; ?>
                    <div class="form-text"><?= gettext('Hiding the address or phone also hides the home address and phone the household shares.') ?></div>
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
<?php endif; ?>
