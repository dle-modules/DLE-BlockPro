#!/bin/sh
# Run only in an isolated disposable PHP container, with an empty lab database.
set -eu
cd /tmp
test ! -e site
mkdir site
cd site
cp -R /original/engine /original/language /original/install.php .
mkdir -p engine/data engine/cache/system/plugins templates/Air uploads/posts public
test ! -e engine/data/dbconfig.php
touch engine/data/dbconfig.php
# Extract the schema and the two unmodified installer functions from this DLE 22 distribution.
echo '<?php' >/tmp/schema.php
sed -n '2273,3572p' install.php >>/tmp/schema.php
echo '<?php' >/tmp/installer.php
sed -n '251,545p' engine/ajax/plugins.php >>/tmp/installer.php
sed -n '4993,5019p' engine/inc/include/functions.inc.php >>/tmp/installer.php
php -l /tmp/schema.php
php -l /tmp/installer.php
php /repo/tests/unit.php
php /repo/tests/lab.php
