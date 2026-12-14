<?php

namespace Tests\Data;

class EmailVerificationTestData
{
    const NEW_EMAIL = 'new.address@example.org';

    const OTHER_EMAIL = 'other.address@example.org';

    const TOKEN = 'a-valid-confirmation-token';

    const WRONG_TOKEN = 'a-wrong-confirmation-token';

    const EXPIRATION_MINUTES = 60;

    const PASSWORD = 'password';

    const NEW_PASSWORD = 'a-new-password-1';

    const USERNAME = 'John DOE';

    const LOCALHOST_APP_URL = 'https://2fa.example.org/subdir';

    const FORGED_HOST = 'attacker.example';

    const REVERSE_PROXY_GUARD = 'reverse-proxy-guard';

    const PROXY_ADMIN_NAME = 'proxyadmin';

    const SSO_PROVIDER = 'github';

    const RESTRICT_LIST = 'allowed@example.org';
}
