#!/bin/sh
set -eu
find backend public fcc-runtime tests tps/plugins/tps-smm tps/plugins/tps-tcrm tps/plugins/tps-seo-manager tps/plugins/tps-image-optimizer -type f -name '*.php' -exec php -l {} +
for test in rbac operational-auth operational-workspaces fcc-access fcc-environments staff-management smm-meta analytics-api; do
  php "tests/$test.php"
done
php tps/plugins/tps-seo-manager/tests/PluginTest.php
php tps/plugins/tps-image-optimizer/tests/PluginTest.php
