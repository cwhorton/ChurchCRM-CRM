/// <reference types="cypress" />

import { CHILD, createHousehold, HEAD, SPOUSE, setDirectoryChoice } from "../../../support/directory-listing";
import { pdfText } from "../../../support/pdf-text";

const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const SINGLE_FAMILY = `Brennick${suffix}`;
const AVERY = `Avery${suffix}`;
const BLAIR = `Blair${suffix}`;
const CASEY = `Casey${suffix}`;
const DORIAN = `Dorian${suffix}`;

const printDirectory = () =>
    cy
        .request({
            method: "POST",
            url: "/people/reports/directory",
            form: true,
            encoding: "binary",
            body: new URLSearchParams([
                ["sDirClassifications[]", "1"],
                ["sDirRoleHead[]", "1"],
                ["sDirRoleSpouse[]", "2"],
                ["sDirRoleChild[]", "3"],
                ["bDirAddress", "1"],
                ["bDirFamilyPhone", "1"],
                ["bDirPersonalCell", "1"],
                ["bDirPersonalEmail", "1"],
                ["sDirLayout", "pages"],
                ["NumCols", "1"],
                ["PageSize", "letter"],
                ["FSize", "10"],
            ]).toString(),
        })
        .then((response) => pdfText(response.body).then((lines) => lines.join("\n")));

describe("Secretary prints the church directory without the details people hide", () => {
    const familyIds = [];
    const ids = {};

    before(() => {
        createHousehold({ name: FAMILY, address1: "12 Larch Row", city: "Springfield", homePhone: "555-010-4400" }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD, email: `avery${suffix}@example.com`, cellPhone: "555-010-4401" },
            { firstName: BLAIR, lastName: FAMILY, roleId: SPOUSE, email: `blair${suffix}@example.com`, cellPhone: "555-010-4402" },
            { firstName: CASEY, lastName: FAMILY, roleId: CHILD, birthDate: "2012-05-06", cellPhone: "555-010-4403" },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
        createHousehold({ name: SINGLE_FAMILY, address1: "3 Birch Lane", city: "Springfield" }, [
            { firstName: DORIAN, lastName: SINGLE_FAMILY, roleId: HEAD, email: `dorian${suffix}@example.com`, cellPhone: "555-010-4404" },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
    });

    beforeEach(() => {
        cy.setupAdminSession();
    });

    after(() => {
        cy.cleanupFamilies(familyIds);
    });

    it("leaves out the email of a person who hides it", () => {
        setDirectoryChoice(ids[DORIAN], { listed: true, hide: { email: true } });
        printDirectory().then((text) => {
            expect(text).to.contain(DORIAN);
            expect(text).to.contain("3 Birch Lane");
            expect(text).to.contain("010-4404");
            expect(text).to.not.contain(`dorian${suffix}@example.com`);
        });
        setDirectoryChoice(ids[DORIAN], { listed: true, hide: { email: false } });
    });

    it("leaves out the household phone with the phones of the spouse who hides them", () => {
        setDirectoryChoice(ids[BLAIR], { listed: true, hide: { phone: true } });
        printDirectory().then((text) => {
            expect(text).to.contain("12 Larch Row");
            expect(text).to.not.contain("010-4400");
            expect(text).to.not.contain("010-4402");
            expect(text).to.contain("010-4401");
            expect(text).to.contain("010-4403");
        });
        setDirectoryChoice(ids[BLAIR], { listed: true, hide: { phone: false } });
    });

    it("leaves out the household address when an adult who left the directory hides it", () => {
        setDirectoryChoice(ids[AVERY], { listed: false, hide: { address: true } });
        printDirectory().then((text) => {
            expect(text).to.contain(BLAIR);
            expect(text).to.not.contain(AVERY);
            expect(text).to.not.contain("12 Larch Row");
            expect(text).to.contain("010-4400");
        });
        setDirectoryChoice(ids[AVERY], { listed: true, hide: { address: false } });
    });
});
