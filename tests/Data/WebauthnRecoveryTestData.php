<?php

namespace Tests\Data;

class WebauthnRecoveryTestData
{
    const CREDENTIAL_ID = '-VOLFKPY-_FuMI_sJ7gMllK76L3VoRUINj6lL_Z3qDg';

    const OTHER_CREDENTIAL_ID = 'Zm9vYmFyZm9vYmFyZm9vYmFyZm9vYmFyZm9vYmFyZm8';

    const WRONG_CODE = 'WRONG-CODE-0000-0000';

    const PASSWORD = 'password';

    const WRONG_PASSWORD = 'bad_password';

    const UNKNOWN_EMAIL = 'unknown@example.org';

    const DELAY_HOURS = 24;

    const WINDOW_HOURS = 24;

    const CODE_COUNT = 10;
}
