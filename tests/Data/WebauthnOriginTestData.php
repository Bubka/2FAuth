<?php

namespace Tests\Data;

class WebauthnOriginTestData
{
    const APP_URL = 'https://login.example.test';

    const APP_ORIGIN = 'https://login.example.test';

    const CHILD_ORIGIN = 'https://evil.login.example.test';

    const PARENT_ORIGIN = 'https://example.test';

    const FOREIGN_ORIGIN = 'https://attacker.invalid';

    const INSECURE_ORIGIN = 'http://login.example.test';

    const ALLOWED_EXTRA_ORIGIN = 'https://app.example.test';

    const ALLOWED_EXTRA_HOST = 'app.example.test';

    const PORT_ORIGIN = 'https://login.example.test:8443';

    const RELYING_PARTY_ID = 'example.test';

    const ANDROID_ORIGIN = 'android:apk-key-hash:abc123';

    const EMAIL = 'john.doe@example.test';

    const CREDENTIAL_ID = 'Zm9vYmFyZm9vYmFyZm9vYmFyZm9vYmFyZm9vYmFyZm8';

    const USER_HANDLE = '3b758ac868b74307a7e96e69ae187339';
}
