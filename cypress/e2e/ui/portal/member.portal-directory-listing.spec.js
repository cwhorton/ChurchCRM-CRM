/// <reference types="cypress" />

import { inOwnCookieJar } from "../../../support/cookie-jar";
import { CHILD, createHousehold, HEAD, openDirectoryListing } from "../../../support/directory-listing";

// Mathew Campbell (2) is a seeded Member who may open the Member Portal directory.
const VIEWER = 2;
const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;
const CASEY = `Casey${suffix}`;
const SETTINGS = ["bPortalShowDirectory", "bAllowLoginAsPerson", "bLoginAsPersonCanWrite"];

const setSetting = (name, value) => inOwnCookieJar(() => cy.makePrivateAdminAPICall("POST", `/admin/api/system/config/${name}`, { value }, 200));

const portalDirectoryIds = () => {
    cy.useMemberSession(VIEWER);
    return cy.request("/api/portal/directory").then(({ body }) => body.groups.flatMap((group) => group.entries).flatMap((entry) => entry.members.map((person) => person.id)));
};

const chooseInPortal = (listed) => {
    cy.intercept("POST", "**/api/portal/me/directory").as("saveDirectory");
    cy.visit("/portal/profile");
    cy.get("#portal-profile-directory-link").click();
    cy.location("pathname").should("match", /\/portal\/profile\/directory$/);
    if (listed) {
        cy.get("#portal-directory-listed").check();
    } else {
        cy.get("#portal-directory-listed").uncheck();
    }
    cy.get("#portal-directory-save").click();
    cy.wait("@saveDirectory").its("response.statusCode").should("eq", 200);
};

before(() => {
    cy.rememberTestEnv(["admin.api.key"]);
});

describe("Member chooses whether they are in the church directory", () => {
    const familyIds = [];
    const saved = {};
    let memberId;
    let childId;

    before(() => {
        SETTINGS.forEach((name) => {
            cy.getSystemConfig(name).then((value) => {
                saved[name] = value;
            });
        });
        inOwnCookieJar(() => cy.makePrivateAdminAPICall("POST", "/admin/api/member-portal/directory", { listed: [1], viewers: [1], browse: true }, 200));
        setSetting("bPortalShowDirectory", "1");
        createHousehold({ name: FAMILY }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD, email: `avery${suffix}@example.com` },
            { firstName: CASEY, lastName: FAMILY, roleId: CHILD, birthDate: "2012-05-06", email: `casey${suffix}@example.com` },
        ]).then((household) => {
            familyIds.push(household.familyId);
            memberId = household.ids[AVERY];
            childId = household.ids[CASEY];
        });
    });

    after(() => {
        Object.entries(saved).forEach(([name, value]) => cy.restoreSystemConfig(name, value));
        cy.cleanupFamilies(familyIds);
    });

    it("leaves the directory from Profile, and staff see that they chose it", () => {
        portalDirectoryIds().should("include", memberId);

        cy.useMemberSession(memberId);
        cy.visit("/portal/profile");
        cy.get("#portal-profile-directory-summary").should("contain.text", "Listed");
        chooseInPortal(false);
        cy.get("#portal-toasts").should("contain.text", "Your directory choice has been saved.");
        cy.get("#portal-directory-summary").should("have.attr", "data-listed", "0").and("contain.text", "Not listed");
        cy.reload();
        cy.get("#portal-directory-listed").should("not.be.checked");

        portalDirectoryIds().should("not.include", memberId);

        cy.setupAdminSession();
        cy.visit(`/people/view/${memberId}`);
        cy.get("#person-directory-status").should("have.text", "Not listed");
        cy.get(".timeline-container").should("contain.text", "Directory (via the Member Portal): Not listed");
        openDirectoryListing();
        cy.get("#person-directory-self-opt-out")
            .should("be.visible")
            .invoke("text")
            .should("match", /chose on [A-Z][a-z]+ \d{1,2}, \d{4} not to be listed/);
    });

    it("joins the directory again", () => {
        cy.useMemberSession(memberId);
        chooseInPortal(true);
        cy.get("#portal-directory-summary").should("have.attr", "data-listed", "1");
        portalDirectoryIds().should("include", memberId);
    });

    it("shows every detail until they untick one, and hides their phone numbers while staying listed", () => {
        cy.useMemberSession(memberId);
        cy.intercept("POST", "**/api/portal/me/directory").as("saveDirectory");
        cy.visit("/portal/profile/directory");
        cy.get("legend").should("contain.text", "Show in the directory");
        cy.get("#portal-directory-show-hint").should("contain.text", "household shares");
        ["address", "phone", "email", "birthday", "wedding"].forEach((field) => cy.get(`#portal-directory-show-${field}`).should("be.checked"));
        cy.get("#portal-directory-show-phone").uncheck();
        cy.get("#portal-directory-save").click();
        cy.wait("@saveDirectory")
            .its("request.body")
            .should("deep.eq", { listed: true, show: { address: true, phone: false, email: true, birthday: true, wedding: true } });
        cy.get("#portal-directory-summary").should("contain.text", "Listed; hides phone");
        cy.reload();
        cy.get("#portal-directory-show-phone").should("not.be.checked").check();
        cy.get("#portal-directory-save").click();
        cy.wait("@saveDirectory");
        cy.get("#portal-directory-summary").should("contain.text", "Listed").and("not.contain.text", "hides");
    });

    it("hides their birthday and the family's wedding date as head of household", () => {
        cy.useMemberSession(memberId);
        cy.intercept("POST", "**/api/portal/me/directory").as("saveDirectory");
        cy.visit("/portal/profile/directory");
        cy.get("#portal-directory-wedding-hint").should("contain.text", "spouse");
        cy.get("#portal-directory-show-birthday").uncheck();
        cy.get("#portal-directory-show-wedding").uncheck();
        cy.get("#portal-directory-save").click();
        cy.wait("@saveDirectory").its("response.statusCode").should("eq", 200);
        cy.get("#portal-directory-summary").should("contain.text", "Listed; hides birthday, wedding date");
        cy.reload();
        cy.get("#portal-directory-show-birthday").should("not.be.checked").check();
        cy.get("#portal-directory-show-wedding").should("not.be.checked").check();
        cy.get("#portal-directory-save").click();
        cy.wait("@saveDirectory");
        cy.get("#portal-directory-summary").should("not.contain.text", "hides");
    });

    it("offers a child their birthday but not the family's wedding date", () => {
        cy.useMemberSession(childId);
        cy.visit("/portal/profile/directory");
        cy.get("#portal-directory-show-birthday").should("be.checked");
        cy.get("#portal-directory-show-wedding").should("not.exist");
        cy.get("#portal-directory-wedding-hint").should("not.exist");
    });

    it("keeps the choice while the Member Portal directory is switched off, for the printed directory", () => {
        setSetting("bPortalShowDirectory", "0");
        cy.useMemberSession(memberId);
        chooseInPortal(false);
        cy.get("#portal-directory-summary").should("have.attr", "data-listed", "0");
        chooseInPortal(true);
        setSetting("bPortalShowDirectory", "1");
    });

    it("opens for a staff member's own record in the portal", () => {
        cy.setupAdminSession();
        cy.visit("/portal/profile/directory");
        cy.get("#portal-directory-listed").should("be.checked");
        cy.get("#portal-directory-save").should("be.visible");
    });

    it("refuses the change during Login as Person, even where Login as Person may make changes", () => {
        setSetting("bAllowLoginAsPerson", "1");
        setSetting("bLoginAsPersonCanWrite", "1");
        cy.setupAdminSession();
        cy.request(`/people/view/${VIEWER}`).then(({ body }) =>
            cy.request({
                method: "POST",
                url: `/admin/api/person/${VIEWER}/login-as-person`,
                headers: { "X-CSRF-Token": body.match(/data-csrf-token="([^"]+)"/)[1] },
                body: {},
            }),
        );
        cy.request("/portal/profile/directory").then(({ body }) => {
            const token = body.match(/name="csrf_token"\s+value="([a-f0-9]+)"/i)[1];
            cy.request({
                method: "POST",
                url: "/api/portal/me/directory",
                headers: { "X-CSRF-Token": token },
                body: { listed: false },
                failOnStatusCode: false,
            }).then(({ status, body: answer }) => {
                expect(status).to.eq(403);
                expect(answer.message).to.eq("Only the member can change their directory listing here. Use the person page instead.");
            });
            cy.request({ method: "POST", url: "/portal/login-as-person/stop", form: true, body: { csrf_token: token }, followRedirect: false });
        });
        portalDirectoryIds().should("include", VIEWER);
    });
});
