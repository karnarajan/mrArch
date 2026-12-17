# mrArch
Know your site. Own your project

## Deployment

Every push to `main` uploads the site to GoDaddy hosting (royalcalif.com/mrarch) via `.github/workflows/deploy-godaddy.yml`
(FTPS, only changed files are sent). Set the `FTP_SERVER`, `FTP_USERNAME` and `FTP_PASSWORD`
repository secrets first; see the comments at the top of the workflow. You can also run it by hand
from the Actions tab ("Deploy to GoDaddy" > Run workflow).
