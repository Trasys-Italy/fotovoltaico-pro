#!/bin/sh
set -eu
find backend public fcc-runtime tests -type f -name '*.php' -exec php -l {} +
for test in rbac operational-auth operational-workspaces fcc-access fcc-environments staff-management; do
  php "tests/$test.php"
done
