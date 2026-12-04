# Contributing

Start from the default branch. Include a regression test for each behavior
change and update examples if the API changes. Keep PHP 7.4 syntax compatible.
Use synthetic fixtures. Do not include partner keys, personal data or production
payloads in issues, tests or logs.

Run `composer validate --strict`, `composer install`, `composer test` and `composer test:example`. Keep the default installation independent of
Messenger, Guzzle and Monolog. Test optional integrations separately.
