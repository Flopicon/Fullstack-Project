$ErrorActionPreference = "Stop"

Push-Location (Split-Path -Parent $PSScriptRoot)

try {
    docker compose exec -T `
        -e APP_ENV=testing `
        -e DB_CONNECTION=pgsql `
        -e DB_HOST=postgres `
        -e DB_PORT=5432 `
        -e DB_DATABASE=prettier_test `
        -e DB_URL= `
        -e SESSION_DRIVER=array `
        -e CACHE_STORE=array `
        -e QUEUE_CONNECTION=sync `
        -e MAIL_MAILER=array `
        -e BROADCAST_CONNECTION=null `
        -e BCRYPT_ROUNDS=4 `
        backend php vendor/bin/phpunit @args

    $testExitCode = $LASTEXITCODE
}
finally {
    Pop-Location
}

exit $testExitCode