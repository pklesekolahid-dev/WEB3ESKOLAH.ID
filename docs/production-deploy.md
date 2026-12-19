# Deploy production

Every push to `main` runs `.github/workflows/deploy-production.yml`:

1. GitHub Actions builds assets, runs the tests, installs production Composer packages.
2. `scripts/deploy_production.py` uploads one tarball and `deploy/server/deploy.sh` over SFTP
   to `~/web3-deploy/` on the cPanel account.
3. A cron job on that account runs `~/web3-deploy/deploy.sh` every minute. It unpacks the release
   into `~/web3-app/releases/<sha>`, links the shared `.env`, `storage` and upload folders,
   caches config and views, checks the database connection, then switches `~/web3-app/current`.
4. The workflow waits for `~/web3-deploy/status/<sha>` and checks the site. On failure it prints
   only the error lines, because workflow logs are public.

The domain's document root is `~/web3-app/current/public`. A failed install leaves the
previous release live. The last three releases are kept.

## Repository secrets

| Secret | Value |
|---|---|
| `DEPLOY_SSH_KEY` | Private key whose public half is authorized in cPanel → SSH Access. Anyone with it can read and change every site in the account. |
| `DEPLOY_HOST` | SSH host name of the cPanel server |
| `DEPLOY_USER` | cPanel user name |
| `DEPLOY_HOST_KEY` | The server's `known_hosts` line, for example `host ssh-ed25519 AAAA...` |
| `DEPLOY_SITE` | Site URL, `https://...` |

## Not automatic

- **Database migrations.** The production database was imported from a dump and its
  `migrations` table does not match this repository. Run schema changes by hand after
  checking them against the live tables.
- **`.env`.** Lives only on the server at `~/web3-app/shared/.env`. Edit it with cPanel File
  Manager. `APP_KEY` is generated on the first install when empty.
- **Uploaded files.** Stored in `~/web3-app/shared/public/<folder>`; they never come from Git.

## Server setup

- Cron: `* * * * * /bin/bash $HOME/web3-deploy/deploy.sh >> $HOME/web3-deploy/cron.log 2>&1`
- Rerun a deploy: Actions → Deploy production → Run workflow.
