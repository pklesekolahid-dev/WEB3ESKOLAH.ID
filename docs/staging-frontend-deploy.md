# Deploy frontend staging

Target: `https://projek1.cp3rdmkemenag.my.id`. Workflow `Staging frontend` runs on pushes to `staging`. With no mode set it only builds and tests. It publishes four public Blade views plus the Vite manifest and its referenced assets; backend changes, database, `.env`, admin views, uploads, and production are not part of this workflow.

## Set up cPanel and GitHub once

1. Under **cPanel → FTP Accounts**, create two dedicated accounts rooted at these paths, not at the app root and never with the primary cPanel login:
   - `/home/dejcp3rd/web3-staging-app/resources/views`
   - `/home/dejcp3rd/web3-staging-app/public/build`

   Use the full login shown by cPanel. The service must support explicit FTPS on `tiga.arvacloud.com:21`, certificate verification, protected data transfers, and FTP rename-over-existing within the destination directory. Do not fall back to plain FTP.
2. In **GitHub → Settings → Environments → staging**, restrict deployments to the **branch** `staging` and add environment secrets `STAGING_FTPS_VIEWS_USER`, `STAGING_FTPS_VIEWS_PASSWORD`, `STAGING_FTPS_BUILD_USER`, `STAGING_FTPS_BUILD_PASSWORD`. Never commit or share those secrets. Restrict who can push changes to the workflow on `staging`; anyone who can change that trusted branch can run code with its deployment credentials.
3. Set environment variable `STAGING_FRONTEND_MODE` to `preflight` and push to `staging`. The job reads the four remote views and compares the remote manifest to the public staging manifest; it writes nothing. This is a target sanity check, not a substitute for verifying the account roots. The first real deploy is the test for write and rename permissions.
4. After a successful preflight and after preserving a copy of the served views and build manifest outside `public`, set the variable to `deploy`. Push to `staging` to build, test, and publish. Clear the variable to disable uploads without disabling build/tests.

## Failure and rollback

Assets upload first; old hashed assets remain available. The deployer reads the previous views and manifest before making changes, and attempts to restore them if upload or the public smoke test fails. This is not an atomic site-wide release. If the runner is stopped or a connection breaks during rollback, restore the four views and manifest from a private backup in cPanel and verify the homepage, public assets, and login page. A successfully published version can also be reverted by pushing a commit that restores the earlier frontend. Do not remove old hashed assets until cached pages no longer need them.

Until FTPS login, write/rename, and public smoke checks pass from a GitHub runner, use File Manager for staging updates. No shell or database migration is required for the frontend-only workflow.
