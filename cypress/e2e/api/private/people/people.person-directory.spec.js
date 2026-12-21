/// <reference types="cypress" />

import { createHousehold, HEAD } from "../../../../support/directory-listing";

const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;
const NOTHING_HIDDEN = { address: false, phone: false, email: false };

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
            expect(body.directory).to.deep.eq({ listed: false, hide: NOTHING_HIDDEN, summary: "Not listed" });
        });
        choose({ listed: false }).its("body.changed").should("eq", false);
        choose({ listed: true }).its("body.directory").should("deep.eq", { listed: true, hide: NOTHING_HIDDEN, summary: "Listed" });
    });

    it("hides the details asked for and keeps the ones a request leaves out", () => {
        choose({ listed: true, hide: { address: true, phone: true } })
            .its("body.directory")
            .should("deep.eq", { listed: true, hide: { address: true, phone: true, email: false }, summary: "Listed; hides address, phone" });
        choose({ listed: true, hide: { email: true } }).its("body.directory.summary").should("eq", "Listed; hides address, phone, email");
        choose({ listed: true, hide: { address: false, phone: false, email: false } }).its("body.directory.hide").should("deep.eq", NOTHING_HIDDEN);
    });

    [
        ["no listed value", {}],
        ["listed that is not true or false", { listed: "no" }],
        ["an unknown setting", { listed: true, everyone: true }],
        ["hide that is not an object", { listed: true, hide: ["address"] }],
        ["an unknown detail to hide", { listed: true, hide: { birthday: true } }],
        ["a hide value that is not true or false", { listed: true, hide: { email: "yes" } }],
    ].forEach(([what, body]) => {
        it(`refuses ${what} and keeps the person listed`, () => {
            choose(body, 400).its("body.success").should("eq", false);
            choose({ listed: true, hide: NOTHING_HIDDEN }).its("body.changed").should("eq", false);
        });
    });

    it("answers 404 for a person who does not exist", () => {
        choose({ listed: false }, 404, 999999);
    });
});
