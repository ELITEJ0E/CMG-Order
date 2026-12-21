# Product: Deployment user provisioning

## Problem
The same Dashboard is sold two ways. In SaaS, Genie creates the Tenant and its Staff in Keycloak's admin console until the Back Office can (ADR-047). On a site the Tenant runs themselves, their own site admin creates those people, and nothing in the product can do that yet: a new self-hosted install only works if someone inserts a user by hand.

## Success metric
A fresh self-hosted site can go from one site admin to a second person who can sign in and see that site's dashboard, without a database edit. A cloud install still has no public "create an account" page. Measured by a manual run of each path once per release.

## Announcement — the blog post before the feature
You can run Beely as a cloud service or on your own site, and the dashboard is the same either way. In the cloud, Genie sets up your company and the people who sign in. On your own site, your site admin adds those people. Visitors cannot sign themselves up in either case. The person who opens the dashboard still sees the same reports and Ask Beely.

## Screens
- `mockups/site-admin-create-user.html` — the self-hosted site admin adds a person to this site.
- No screen in this app for the cloud path. Genie creates the Tenant and its Staff in Keycloak's admin console until the Back Office can (ADR-047). This app only lets those people sign in.
