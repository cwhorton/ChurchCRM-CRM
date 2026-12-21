/// <reference types="cypress" />

import { createHousehold, HEAD } from "../../../../support/directory-listing";

const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;

describe("POST /api/person/{id}/directory", () => {
    const familyIds = [];
    let personId;

    const choose = (body, status = 200, id = personId) => cy.makePrivateAdminAPICall("POST", `/api/person/${id}/directory`, body, status);

    before(() => {
        createHousehold({ name: FAMILY }, [{ firstName: AVERY, lastName: FAMILY, roleId: HEAD }]).then((household) => {
            familyIds.push(household.familyId);
            personId = household.ids[AVERY];
        });
    });

    after(() => {
        cy.cleanupFamilies(familyIds);
    });

    it("saves the choice, describes it and says whether it changed", () => {
        choose({ listed: false }).then(({ body }) => {
            expect(body.success).to.eq(true);
            expect(body.changed).to.eq(true);
            expect(body.directory).to.deep.eq({ listed: false, summary: "Not listed" });
        });
        choose({ listed: false }).its("body.changed").should("eq", false);
        choose({ listed: true }).its("body.directory").should("deep.eq", { listed: true, summary: "Listed" });
    });

    [
        ["no listed value", {}],
        ["listed that is not true or false", { listed: "no" }],
        ["an unknown setting", { listed: true, everyone: true }],
    ].forEach(([what, body]) => {
        it(`refuses ${what} and keeps the person listed`, () => {
            choose(body, 400).its("body.success").should("eq", false);
            choose({ listed: true }).its("body.changed").should("eq", false);
        });
    });

    it("answers 404 for a person who does not exist", () => {
        choose({ listed: false }, 404, 999999);
    });
});
