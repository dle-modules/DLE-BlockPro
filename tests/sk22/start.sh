#!/bin/sh
set -eu
cd /tmp/web
cd /src
tar --exclude=engine/cache --exclude=engine/data --exclude=engine/logs -cf - engine language public templates/Air skadmin.php index.php | tar -xf - -C /tmp/web
cd /tmp/web
mkdir -p engine/data engine/cache/system/plugins engine/logs uploads/posts backup
cp /src/engine/data/rules.json engine/data
echo '<?php' >/tmp/base.php
sed -n '1403,2040p' /install.php >>/tmp/base.php
echo '<?php' >/tmp/schema.php
sed -n '2273,3572p;3576,3580p' /install.php >>/tmp/schema.php
php /suite/setup.php
unset BP_PASS
exec php -d upload_max_filesize=12M -d post_max_size=16M -S 0.0.0.0:8080
