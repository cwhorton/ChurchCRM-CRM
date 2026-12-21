/// <reference types="cypress" />

import { createHousehold, HEAD, SPOUSE, setDirectoryChoice } from "../../../support/directory-listing";
import { pdfText } from "../../../support/pdf-text";

const suffix = Cypress._.random(1e5, 1e6);
const FAMILY = `Quillon${suffix}`;
const AVERY = `Avery${suffix}`;
const BLAIR = `Blair${suffix}`;

describe("Group leader prints the group directory without the people who opted out", () => {
    const familyIds = [];
    const ids = {};
    let groupId;

    before(() => {
        createHousehold({ name: FAMILY }, [
            { firstName: AVERY, lastName: FAMILY, roleId: HEAD, email: `avery${suffix}@example.com` },
            { firstName: BLAIR, lastName: FAMILY, roleId: SPOUSE, email: `blair${suffix}@example.com` },
        ]).then((household) => {
            familyIds.push(household.familyId);
            Object.assign(ids, household.ids);
        });
        cy.makePrivateAdminAPICall("POST", "/api/groups/", { groupName: `Choir ${suffix}` }, 200).then(({ body }) => {
            groupId = body.Id;
            [AVERY, BLAIR].forEach((name) => cy.makePrivateAdminAPICall("POST", `/api/groups/${groupId}/addperson/${ids[name]}`, {}, 200));
        });
        cy.then(() => setDirectoryChoice(ids[BLAIR], { listed: false }));
    });

    after(() => {
        cy.then(() => groupId && cy.makePrivateAdminAPICall("DELETE", `/api/groups/${groupId}`, null, [200, 404]));
        cy.cleanupFamilies(familyIds);
    });

    it("prints only the members who stay listed", () => {
        cy.setupAdminSession();
        cy.request({
            method: "POST",
            url: "/groups/reports/group-directory",
            form: true,
            encoding: "binary",
            body: { GroupID: groupId, GroupRole: "", EmailEnable: "1" },
        })
            .then((response) => {
                expect(response.headers["content-type"]).to.include("application/pdf");
                return pdfText(response.body);
            })
            .then((lines) => {
                const text = lines.join("\n");
                expect(text).to.contain(AVERY);
                expect(text).to.contain(`avery${suffix}@example.com`);
                expect(text).to.not.contain(BLAIR);
                expect(text).to.not.contain(`blair${suffix}@example.com`);
            });
    });
});
