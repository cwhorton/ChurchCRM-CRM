// Households for the directory listing specs, made through the API and removed with
// cy.cleanupFamilies(), and a person's directory choice, set the way staff set it.

import { inOwnCookieJar } from "./cookie-jar";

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

/** Sets a person's directory choice as staff do; the browser keeps its own session. */
export const setDirectoryChoice = (personId, choice) =>
    inOwnCookieJar(() => cy.makePrivateAdminAPICall("POST", `/api/person/${personId}/directory`, choice, 200));
