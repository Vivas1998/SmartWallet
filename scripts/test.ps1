$ErrorActionPreference = 'Stop'

$projectDirectory = Split-Path -Parent $PSScriptRoot
$testingDatabase = 'smartwallet_test'

if (-not $testingDatabase.EndsWith('_test')) {
    throw 'La base de pruebas debe terminar en _test. Ejecución cancelada para proteger los datos reales.'
}

Push-Location $projectDirectory

try {
    docker compose --profile testing up -d --wait mysql_test

    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo iniciar la base de pruebas.'
    }

    docker compose --profile testing run --build --rm --no-deps test_runner sh -lc 'composer install --no-interaction --prefer-dist && php artisan test'

    if ($LASTEXITCODE -ne 0) {
        throw 'La suite automática ha detectado errores.'
    }
}
finally {
    docker compose --profile testing stop mysql_test
    Pop-Location
}
