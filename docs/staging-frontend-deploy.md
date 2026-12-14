# Deploy frontend staging

Target: `https://projek1.cp3rdmkemenag.my.id`. Workflow `Staging frontend` runs on pushes to `staging`. With no mode set it only builds and tests. It publishes four public Blade views plus the Vite manifest and its referenced assets; backend changes, database, `.env`, admin views, uploads, and production are not part of this workflow.

## Set up cPanel and GitHub once

The workflow transfers files over SFTP (port 22) with an SSH key. Shell access is not needed.

1. Create a key pair without a passphrase that is used only for this workflow. In **cPanel → SSH Access → Manage SSH Keys**, import the public key and authorize it.
2. In **GitHub → Settings → Environments → staging**, restrict deployments to the **branch** `staging` and add the environment secret `STAGING_SSH_KEY` with the private key. Never commit or share it.
3. Set environment variable `STAGING_FRONTEND_MODE` to `preflight` and push to `staging`. The job reads the four remote views and compares the remote manifest to the public staging manifest; it writes nothing.
4. After a successful preflight and after preserving a copy of the served views and build manifest outside `public`, set the variable to `deploy`. Push to `staging` to build, test, and publish. Clear the variable to disable uploads without disabling build/tests.

**The key can read and write every file of the cPanel account, including other sites hosted on it.** The script only touches its allowlist, but anyone who can change the workflow on `staging` can run code with this key, so restrict who can push there. To revoke access, deauthorize or delete the key in cPanel.

## Failure and rollback

Assets upload first; old hashed assets remain available. The deployer reads the previous views and manifest before making changes, and attempts to restore them if upload or the public smoke test fails. This is not an atomic site-wide release. If the runner is stopped or a connection breaks during rollback, restore the four views and manifest from a private backup in cPanel and verify the homepage, public assets, and login page. A successfully published version can also be reverted by pushing a commit that restores the earlier frontend. Do not remove old hashed assets until cached pages no longer need them.

Until SFTP login, write/rename, and public smoke checks pass from a GitHub runner, use File Manager for staging updates. No shell or database migration is required for the frontend-only workflow.
