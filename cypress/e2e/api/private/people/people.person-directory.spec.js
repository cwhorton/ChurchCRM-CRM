/// <reference types="cypress" />

import { CHILD, createHousehold, HEAD } from "../../../../support/directory-listing";

const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;
const CASEY = `Casey${suffix}`;
const EVERYTHING_SHOWN = { address: true, phone: true, email: true, birthday: true, wedding: true };
const listing = (listed, show, summary, weddingApplies = true) => ({ listed, show, summary, weddingApplies });

describe("POST /api/person/{id}/directory", () => {
    const familyIds = [];
    const ids = {};

    const choose = (body, status = 200, id = ids[AVERY]) => cy.makePrivateAdminAPICall("POST", `/api/person/${id}/directory`, body, status);

    before(() => {
        createHousehold({ name: FAMILY }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD },
            { firstName: CASEY, lastName: FAMILY, roleId: CHILD, birthDate: "2012-05-06" },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
    });

    after(() => {
        cy.cleanupFamilies(familyIds);
    });

    it("saves the choice, describes it and says whether it changed", () => {
        choose({ listed: false }).then(({ body }) => {
            expect(body.success).to.eq(true);
            expect(body.changed).to.eq(true);
            expect(body.directory).to.deep.eq(listing(false, EVERYTHING_SHOWN, "Not listed"));
        });
        choose({ listed: false }).its("body.changed").should("eq", false);
        choose({ listed: true }).its("body.directory").should("deep.eq", listing(true, EVERYTHING_SHOWN, "Listed"));
    });

    it("hides the details unticked and keeps the ones a request leaves out", () => {
        choose({ listed: true, show: { address: false, phone: false } })
            .its("body.directory")
            .should("deep.eq", listing(true, { ...EVERYTHING_SHOWN, address: false, phone: false }, "Listed; hides address, phone"));
        choose({ listed: true, show: { email: false } }).its("body.directory.summary").should("eq", "Listed; hides address, phone, email");
        choose({ listed: true, show: EVERYTHING_SHOWN }).its("body.directory.show").should("deep.eq", EVERYTHING_SHOWN);
    });

    it("hides the birthday and the wedding date of a head of household", () => {
        choose({ listed: true, show: { birthday: false, wedding: false } })
            .its("body.directory")
            .should("deep.eq", listing(true, { ...EVERYTHING_SHOWN, birthday: false, wedding: false }, "Listed; hides birthday, wedding date"));
        choose({ listed: true, show: EVERYTHING_SHOWN }).its("body.directory.summary").should("eq", "Listed");
    });

    it("lets a child hide their birthday but not the family's wedding date", () => {
        choose({ listed: true, show: { birthday: false } }, 200, ids[CASEY])
            .its("body.directory")
            .should("deep.eq", listing(true, { ...EVERYTHING_SHOWN, birthday: false }, "Listed; hides birthday", false));
        choose({ listed: true, show: { wedding: false } }, 400, ids[CASEY]).its("body.message").should("contain", "head of household or spouse");
        choose({ listed: true, show: EVERYTHING_SHOWN }, 200, ids[CASEY]).its("body.directory.summary").should("eq", "Listed");
    });

    [
        ["no listed value", {}],
        ["listed that is not true or false", { listed: "no" }],
        ["an unknown setting", { listed: true, everyone: true }],
        ["the old hide object", { listed: true, hide: { email: true } }],
        ["show that is not an object", { listed: true, show: ["address"] }],
        ["an unknown detail to show", { listed: true, show: { photo: false } }],
        ["a show value that is not true or false", { listed: true, show: { email: "no" } }],
    ].forEach(([what, body]) => {
        it(`refuses ${what} and keeps the person listed`, () => {
            choose(body, 400).its("body.success").should("eq", false);
            choose({ listed: true, show: EVERYTHING_SHOWN }).its("body.changed").should("eq", false);
        });
    });

    it("answers 404 for a person who does not exist", () => {
        choose({ listed: false }, 404, 999999);
    });
});
