// Households for the directory listing specs, made through the API and removed with
// cy.cleanupFamilies(). A person's directory choice is written directly: no route sets it.

const FILE = "cypress/support/directory-listing.js";

export const MEMBER_CLASSIFICATION = 1;
export const HEAD = 1;
export const SPOUSE = 2;
export const CHILD = 3;

/**
 * Creates a family of Members and yields `{ familyId, ids }`, where `ids` maps each first name to
 * its person id. First names must be unique in the database: the ids are found by name.
 */
export const createHousehold = (family, members) =>
    cy
        .makePrivateAdminAPICall(
            "POST",
            "/api/families",
            { family, members: members.map((member) => ({ classificationId: MEMBER_CLASSIFICATION, ...member })) },
            201,
        )
        .then(({ body }) => {
            const ids = {};
            members.forEach(({ firstName }) => {
                cy.makePrivateAdminAPICall("GET", `/api/persons/search/${firstName}`, null, 200).then(({ body: found }) => {
                    expect(found, firstName).to.have.length(1);
                    ids[firstName] = found[0].objid;
                });
            });
            return cy.wrap(null).then(() => ({ familyId: body.family.id, ids }));
        });

/** Sets a person's directory choice: `listed` and the `hide` flags for address, phone and email. */
export const setDirectoryChoice = (personId, { listed = true, hide = {} } = {}) =>
    cy
        .dbQuery(
            "UPDATE person_per SET per_DirectoryOptOut = ?, per_DirectoryHideAddress = ?, per_DirectoryHidePhone = ?, per_DirectoryHideEmail = ? WHERE per_ID = ?",
            [listed ? 0 : 1, hide.address ? 1 : 0, hide.phone ? 1 : 0, hide.email ? 1 : 0, personId],
            { fixture: FILE },
        )
        .then((result) => {
            expect(result.error).to.be.null;
        });
