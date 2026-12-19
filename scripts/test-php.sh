#!/bin/sh
set -eu
find backend public fcc-runtime tests tps/plugins/tps-smm tps/plugins/tps-tcrm -type f -name '*.php' -exec php -l {} +
for test in rbac operational-auth operational-workspaces fcc-access fcc-environments staff-management smm-meta analytics-api; do
  php "tests/$test.php"
done
