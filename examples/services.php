<?php
declare(strict_types=1);

use Pereval\Symfony\PerevalServices;
use Symfony\Component\DependencyInjection\ContainerBuilder;

return static function (ContainerBuilder $container): void {
    $secret = '%env(PEREVAL_WEBHOOK_SECRET)%';
    PerevalServices::psr3($container);
    PerevalServices::client($container, '%env(PEREVAL_API_KEY)%', 'https://api.pereval.dating', $secret);
    // For Messenger, call PerevalServices::messenger($container) before webhooks().
    PerevalServices::webhooks($container, $secret);
};
