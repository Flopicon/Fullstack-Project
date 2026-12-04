docker compose exec `
    -e APP_ENV=testing `
    -e DB_CONNECTION=pgsql `
    -e DB_HOST=postgres `
    -e DB_PORT=5432 `
    -e DB_DATABASE=prettier_test `
    -e DB_URL= `
    -e ORDER_EMAIL_NOTIFICATIONS=false `
    -e ORDER_TELEGRAM_NOTIFICATIONS=false `
    -e MAIL_MAILER=array `
    -e QUEUE_CONNECTION=sync `
    backend php vendor/bin/phpunit @args

exit $LASTEXITCODE