#!/bin/sh
set -eu
sdk=$(cd "$1" && pwd)
export COMPOSER=composer.local.json
cp composer.json "$COMPOSER"
composer config repositories.sdk "$(php -r 'echo json_encode(["type"=>"path","url"=>$argv[1],"options"=>["versions"=>["pereval-dating/pereval-php"=>"1.0.x-dev"]]], JSON_THROW_ON_ERROR);' "$sdk")"
composer require 'pereval-dating/pereval-php:1.0.x-dev' --no-update
composer update --no-interaction --prefer-dist
composer test
php examples/offline.php
