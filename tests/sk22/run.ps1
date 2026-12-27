param([string]$Dle = 'D:/OSPanel/domains/DLE',[ValidateRange(1024,65535)][int]$Port=18225)
$ErrorActionPreference='Stop'
$lab='bp-e2e-'+[guid]::NewGuid().ToString('N')
docker volume inspect sk22_code | Out-Null
if ($LASTEXITCODE) {throw 'Expected sk22_code volume'}
$network=docker network create --internal $lab
if ($LASTEXITCODE) {throw 'Network'}
$db=$web=$proxy=$null
$env:BP_PASS=[guid]::NewGuid().ToString('N')
try {
    $db=docker run --rm -d --network $lab --network-alias bp-maria -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=lab mariadb:11 --sql-mode=
    if ($LASTEXITCODE) {throw 'Database'}
    for ($i=0;$i -lt 45;$i++) {
        docker exec $db healthcheck.sh --connect --innodb_initialized 2>$null
        if (!$LASTEXITCODE) {break}
        Start-Sleep 1
    }
    if ($LASTEXITCODE) {throw 'Database timeout'}
    $web=docker run -d --rm --network $lab --network-alias bp-http -e BP_PASS -e "BP_PORT=$Port" -v sk22_code:/src:ro -v "${Dle}/install.php:/install.php:ro" -v "${PSScriptRoot}:/suite:ro" -w /tmp/web sk22-php sh -c 'tr -d "\r" </suite/start.sh | sh'
    if ($LASTEXITCODE) {throw 'PHP'}
    $proxy=docker run --rm -d -p "127.0.0.1:${Port}:80" -v "${PSScriptRoot}/nginx.conf:/etc/nginx/conf.d/default.conf:ro" nginx:1.27-alpine sh -c 'until getent hosts bp-http >/dev/null; do sleep 1; done; exec nginx -g "daemon off;"'
    if ($LASTEXITCODE) {throw 'Local proxy'}
    docker network connect $lab $proxy
    if ($LASTEXITCODE) {throw 'Proxy connection'}
    for ($i=0;$i -lt 35;$i++) {
        try {
            $r=Invoke-WebRequest "http://127.0.0.1:${Port}/skadmin.php" -TimeoutSec 3
            if ($r.Content.Contains('auth-name')) {break}
        } catch {}
        Start-Sleep 1
    }
    if ($i -eq 35) {throw 'Login unavailable'}
    node tests/sk22/accept.mjs $web $db $Port
    if ($LASTEXITCODE) {throw 'Browser checks'}
} finally {
    Remove-Item Env:BP_PASS
    foreach($container in @($proxy,$web,$db)){
        if ($container -match '^[a-f0-9]{64}$') {docker rm -f $container | Out-Null}
    }
    docker network rm $network | Out-Null
}
