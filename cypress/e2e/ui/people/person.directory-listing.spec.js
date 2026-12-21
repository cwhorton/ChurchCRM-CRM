/// <reference types="cypress" />

import { inOwnCookieJar } from "../../../support/cookie-jar";
import { createHousehold, HEAD, SPOUSE } from "../../../support/directory-listing";

// Mathew Campbell (2) is a seeded Member who may open the Member Portal directory.
const VIEWER = 2;
const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;
const BLAIR = `Blair${suffix}`;

const portalDirectoryIds = () => {
    cy.useMemberSession(VIEWER);
    return cy.request("/api/portal/directory").then(({ body }) => body.groups.flatMap((group) => group.entries).flatMap((entry) => entry.members.map((person) => person.id)));
};

before(() => {
    cy.rememberTestEnv(["admin.api.key"]);
});

describe("Secretary takes a person out of the directory on their behalf", () => {
    const familyIds = [];
    const ids = {};

    const asAdmin = (url, body) =>
        cy.request({ method: "POST", url, headers: { "content-type": "application/json", "x-api-key": Cypress.testEnv("admin.api.key") }, body });

    before(() => {
        inOwnCookieJar(() => {
            asAdmin("/admin/api/member-portal/directory", { listed: [1], viewers: [1], browse: true });
            asAdmin("/admin/api/system/config/bPortalShowDirectory", { value: "1" });
        });
        createHousehold({ name: FAMILY }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD },
            { firstName: BLAIR, lastName: FAMILY, roleId: SPOUSE },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
    });

    after(() => {
        cy.cleanupFamilies(familyIds);
        inOwnCookieJar(() => asAdmin("/admin/api/system/config/bPortalShowDirectory", { value: "0" }));
    });

    it("unticks List in the directory, and the person leaves the Member Portal directory", () => {
        cy.setupAdminSession();
        cy.visit(`/people/view/${ids[BLAIR]}`);
        cy.get("#person-directory-status").should("have.text", "Listed");

        cy.intercept("POST", `**/api/person/${ids[BLAIR]}/directory`).as("saveDirectory");
        cy.get("#person-directory-edit").click();
        cy.get("#person-directory-modal").should("be.visible");
        cy.get("#person-directory-listed").should("be.checked").uncheck();
        cy.get("#person-directory-save").click();
        cy.wait("@saveDirectory").its("response.statusCode").should("eq", 200);
        cy.get("#person-directory-modal").should("not.be.visible");
        cy.get("#person-directory-status").should("have.text", "Not listed");

        cy.reload();
        cy.get("#person-directory-status").should("have.text", "Not listed");
        cy.get(".timeline-container").should("contain.text", "Directory: Not listed");

        portalDirectoryIds().then((listed) => {
            expect(listed).to.include(ids[AVERY]);
            expect(listed).to.not.include(ids[BLAIR]);
        });
    });

    it("lists the person again, with no warning when staff took them out", () => {
        cy.setupAdminSession();
        cy.visit(`/people/view/${ids[BLAIR]}`);
        cy.intercept("POST", `**/api/person/${ids[BLAIR]}/directory`).as("saveDirectory");
        cy.get("#person-directory-edit").click();
        cy.get("#person-directory-self-opt-out").should("not.exist");
        cy.get("#person-directory-listed").should("not.be.checked").check();
        cy.get("#person-directory-save").click();
        cy.wait("@saveDirectory");
        cy.get("#person-directory-status").should("have.text", "Listed");

        portalDirectoryIds().should("include", ids[BLAIR]);
    });

    it("hides the person's email addresses while they stay listed", () => {
        cy.setupAdminSession();
        cy.visit(`/people/view/${ids[BLAIR]}`);
        cy.intercept("POST", `**/api/person/${ids[BLAIR]}/directory`).as("saveDirectory");
        cy.get("#person-directory-edit").click();
        cy.get("#person-directory-hide-email").check();
        cy.get("#person-directory-save").click();
        cy.wait("@saveDirectory").its("request.body").should("deep.eq", { listed: true, hide: { address: false, phone: false, email: true } });
        cy.get("#person-directory-status").should("have.text", "Listed; hides email");
        cy.get("#person-directory-modal").should("not.be.visible");
        cy.get("#person-directory-edit").click();
        cy.get("#person-directory-hide-email").should("be.checked").uncheck();
        cy.get("#person-directory-save").click();
        cy.wait("@saveDirectory");
        cy.get("#person-directory-status").should("have.text", "Listed");
    });

    it("shows the setting without an Edit button to staff who cannot edit records", () => {
        cy.setupPersonaSession("notes-only-staff");
        cy.visit(`/people/view/${ids[BLAIR]}`);
        cy.get("#person-directory-status").should("have.text", "Listed");
        cy.get("#person-directory-edit").should("not.exist");
        cy.get("#person-directory-modal").should("not.exist");
    });
});
