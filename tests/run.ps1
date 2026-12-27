param([string]$Dle = 'D:/OSPanel/domains/DLE', [string]$PhpImage = 'sk22-php')
$ErrorActionPreference = 'Stop'
$lab = 'bp7-' + [guid]::NewGuid().ToString('N')
$network = docker network create --internal $lab
if ($LASTEXITCODE) {throw 'Docker network'}
try {
    $db = docker run -d --rm --network $lab --network-alias bp7-db -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=lab mariadb:11
    if ($LASTEXITCODE) {throw 'MariaDB'}
    for ($i=0; $i -lt 45; $i++) {
        docker exec $db healthcheck.sh --connect --innodb_initialized 2>$null
        if (!$LASTEXITCODE) {break}
        Start-Sleep 1
    }
    if ($LASTEXITCODE) {throw 'MariaDB timeout'}
    $php = docker create --network $lab -v "${PWD}:/repo:ro" -v "${Dle}:/original:ro" $PhpImage sh -c 'tr -d "\r" </repo/tests/lab.sh | sh'
    if ($LASTEXITCODE) {throw 'PHP container'}
    $results = docker start -a $php
    $results
    if ($LASTEXITCODE -or $results[-1] -ne 'PASS') {throw 'PHP lab'}
    $results | Set-Content dist/lab-results.txt
    docker cp "${php}:/tmp/ui.json" dist/ui.json
    if ($LASTEXITCODE) {throw 'Fixture'}
    node tests/browser.mjs
    if ($LASTEXITCODE) {throw 'Chromium'}
} finally {
    if ($php) {docker rm -f $php | Out-Null}
    if ($db) {docker stop $db | Out-Null}
    docker network rm $network | Out-Null
}
