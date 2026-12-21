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
// sDateFormatLong in the seed is m/d/Y.
const BIRTHDAY_AVERY = "03/14/1975";
const BIRTHDAY_CASEY = "05/06/2012";
const WEDDING_QUILLON = "06/16/2001";
const WEDDING_BRENNICK = "09/09/1999";

const MEMBERS = [["sDirClassifications[]", "1"]];

const printDirectory = (scope = MEMBERS) =>
    cy
        .request({
            method: "POST",
            url: "/people/reports/directory",
            form: true,
            encoding: "binary",
            body: new URLSearchParams([
                ...scope,
                ["sDirRoleHead[]", "1"],
                ["sDirRoleSpouse[]", "2"],
                ["sDirRoleChild[]", "3"],
                ["bDirAddress", "1"],
                ["bDirBirthday", "1"],
                ["bDirWedding", "1"],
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

const cart = (method, body) => cy.request({ method, url: "/api/cart/", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });

describe("Secretary prints the church directory without the details people hide", () => {
    const familyIds = [];
    const ids = {};

    before(() => {
        createHousehold({ name: FAMILY, address1: "12 Larch Row", city: "Springfield", homePhone: "555-010-4400", weddingDate: "2001-06-16" }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD, birthDate: "1975-03-14", email: `avery${suffix}@example.com`, cellPhone: "555-010-4401" },
            { firstName: BLAIR, lastName: FAMILY, roleId: SPOUSE, email: `blair${suffix}@example.com`, cellPhone: "555-010-4402" },
            { firstName: CASEY, lastName: FAMILY, roleId: CHILD, birthDate: "2012-05-06", cellPhone: "555-010-4403" },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
        createHousehold({ name: SINGLE_FAMILY, address1: "3 Birch Lane", city: "Springfield", weddingDate: "1999-09-09" }, [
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
        setDirectoryChoice(ids[DORIAN], { listed: true, show: { email: false } });
        printDirectory().then((text) => {
            expect(text).to.contain(DORIAN);
            expect(text).to.contain("3 Birch Lane");
            expect(text).to.contain("010-4404");
            expect(text).to.not.contain(`dorian${suffix}@example.com`);
        });
        setDirectoryChoice(ids[DORIAN], { listed: true, show: { email: true } });
    });

    it("leaves out the household phone with the phones of the spouse who hides them", () => {
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { phone: false } });
        printDirectory().then((text) => {
            expect(text).to.contain("12 Larch Row");
            expect(text).to.not.contain("010-4400");
            expect(text).to.not.contain("010-4402");
            expect(text).to.contain("010-4401");
            expect(text).to.contain("010-4403");
        });
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { phone: true } });
    });

    it("leaves out the household address when an adult who left the directory hides it", () => {
        setDirectoryChoice(ids[AVERY], { listed: false, show: { address: false } });
        printDirectory().then((text) => {
            expect(text).to.contain(BLAIR);
            expect(text).to.not.contain(AVERY);
            expect(text).to.not.contain("12 Larch Row");
            expect(text).to.contain("010-4400");
        });
        setDirectoryChoice(ids[AVERY], { listed: true, show: { address: true } });
    });

    it("prints birthdays and wedding dates until someone hides them", () => {
        printDirectory().then((text) => {
            expect(text).to.contain(BIRTHDAY_AVERY);
            expect(text).to.contain(BIRTHDAY_CASEY);
            expect(text).to.contain(WEDDING_QUILLON);
            expect(text).to.contain(WEDDING_BRENNICK);
        });
    });

    it("leaves out the birthday of a person who hides it", () => {
        setDirectoryChoice(ids[CASEY], { listed: true, show: { birthday: false } });
        printDirectory().then((text) => {
            expect(text).to.contain(CASEY);
            expect(text).to.not.contain(BIRTHDAY_CASEY);
            expect(text).to.contain(BIRTHDAY_AVERY);
        });
        setDirectoryChoice(ids[CASEY], { listed: true, show: { birthday: true } });
    });

    it("leaves out the household's wedding date when the spouse hides it", () => {
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { wedding: false } });
        printDirectory().then((text) => {
            expect(text).to.contain(BLAIR);
            expect(text).to.not.contain(WEDDING_QUILLON);
            expect(text).to.contain(WEDDING_BRENNICK);
            expect(text).to.contain(BIRTHDAY_AVERY);
        });
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { wedding: true } });
    });

    it("leaves out the wedding date of a one-person entry whose head of household hides it", () => {
        setDirectoryChoice(ids[DORIAN], { listed: true, show: { wedding: false } });
        printDirectory().then((text) => {
            expect(text).to.contain(DORIAN);
            expect(text).to.not.contain(WEDDING_BRENNICK);
            expect(text).to.contain(WEDDING_QUILLON);
        });
        setDirectoryChoice(ids[DORIAN], { listed: true, show: { wedding: true } });
    });

    it("leaves out hidden birthdays and wedding dates in a cart directory too", () => {
        setDirectoryChoice(ids[CASEY], { listed: true, show: { birthday: false } });
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { wedding: false } });
        cart("DELETE", {});
        cart("POST", { Family: familyIds[0] });
        printDirectory([["cartdir", "M"]]).then((text) => {
            expect(text).to.contain(CASEY);
            expect(text).to.not.contain(BIRTHDAY_CASEY);
            expect(text).to.not.contain(WEDDING_QUILLON);
            expect(text).to.contain(BIRTHDAY_AVERY);
        });
        cart("DELETE", {});
        setDirectoryChoice(ids[CASEY], { listed: true, show: { birthday: true } });
        setDirectoryChoice(ids[BLAIR], { listed: true, show: { wedding: true } });
    });
});
