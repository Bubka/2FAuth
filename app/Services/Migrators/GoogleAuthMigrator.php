<?php

namespace App\Services\Migrators;

use App\Exceptions\InvalidMigrationDataException;
use App\Exceptions\MigrationLimitExceededException;
use App\Models\TwoFAccount;
use App\Protobuf\GAuthValueMapping;
use App\Protobuf\GoogleAuth\Payload;
use App\Protobuf\GoogleAuth\Payload\Algorithm;
use App\Protobuf\GoogleAuth\Payload\DigitCount;
use App\Protobuf\GoogleAuth\Payload\OtpType;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ParagonIE\ConstantTime\Base32;
use TypeError;

class GoogleAuthMigrator extends Migrator
{
    /**
     * Upper bound of the encoded size of one OtpParameters record, used to cap the raw payload size.
     */
    protected const MAX_RECORD_BYTES = 512;

    /**
     * Convert Google Authenticator migration URI to a set of TwoFAccount objects.
     *
     * @param  mixed  $migrationPayload  migration uri provided by Google Authenticator export feature
     * @return Collection<int|string, TwoFAccount> The converted accounts
     */
    public function migrate(mixed $migrationPayload) : Collection
    {
        try {
            $migrationData = base64_decode(urldecode(Str::replace('otpauth-migration://offline?data=', '', strval($migrationPayload))));
            $this->assertWireDataWithinLimits($migrationData);
            $protobuf = new Payload;
            $protobuf->mergeFromString($migrationData);
            $otpParameters = $protobuf->getOtpParameters();
        } catch (MigrationLimitExceededException $ex) {
            throw $ex;
        } catch (Exception $ex) {
            Log::error('Protobuf failed to get OTP parameters from provided migration URI');
            Log::error($ex->getMessage());

            throw new InvalidMigrationDataException('Google Authenticator');
        }

        /**
         * @var array<int|string, TwoFAccount> $twofaccounts
         */
        $twofaccounts = [];

        foreach ($otpParameters->getIterator() as $key => $otp_parameters) {
            try {
                $parameters              = [];
                $parameters['otp_type']  = GAuthValueMapping::OTP_TYPE[OtpType::name($otp_parameters->getType())];
                $parameters['service']   = $otp_parameters->getIssuer();
                $parameters['account']   = str_replace($parameters['service'] . ':', '', $otp_parameters->getName());
                $parameters['secret']    = $this->toBase32($otp_parameters->getSecret());
                $parameters['algorithm'] = GAuthValueMapping::ALGORITHM[Algorithm::name($otp_parameters->getAlgorithm())];
                $parameters['digits']    = GAuthValueMapping::DIGIT_COUNT[DigitCount::name($otp_parameters->getDigits())];
                $parameters['counter']   = $parameters['otp_type'] === TwoFAccount::HOTP ? $otp_parameters->getCounter() : null;
                $parameters['period']    = $parameters['otp_type'] === TwoFAccount::TOTP ? $otp_parameters->getPeriod() : null;

                $twofaccounts[$key] = new TwoFAccount;
                $twofaccounts[$key]->fillWithOtpParameters($parameters);
            } catch (Exception $exception) {
                Log::error(sprintf('Cannot instanciate a TwoFAccount object with OTP parameters from imported item #%s', $key));
                Log::debug($exception->getMessage());

                // The token failed to generate a valid account so we create a fake account to be returned.
                $fakeAccount           = new TwoFAccount;
                $fakeAccount->id       = TwoFAccount::FAKE_ID;
                $fakeAccount->otp_type = $fakeAccount::TOTP;
                // Only basic fields are filled to limit the risk of another exception.
                $fakeAccount->account = $otp_parameters->getName() ?? __('message.invalid_account');
                $fakeAccount->service = $otp_parameters->getIssuer() ?? __('message.invalid_service');
                // The secret field is used to pass the error, not very clean but will do the job for now.
                $fakeAccount->secret = $exception->getMessage();

                $twofaccounts[$key] = $fakeAccount;
            }
        }

        return collect($twofaccounts);
    }

    /**
     * Check the size and the number of OtpParameters records of the raw protobuf data
     * without instantiating any message, so the limits apply before the parser
     * allocates one object per record.
     *
     * @throws MigrationLimitExceededException
     * @throws InvalidMigrationDataException
     */
    protected function assertWireDataWithinLimits(string $data) : void
    {
        $maxAccounts = $this->maxAccounts();
        $length      = strlen($data);

        if ($length > $maxAccounts * self::MAX_RECORD_BYTES) {
            throw new MigrationLimitExceededException((string) $maxAccounts);
        }

        $offset  = 0;
        $records = 0;

        while ($offset < $length) {
            $tag      = $this->readVarint($data, $offset);
            $wireType = $tag & 0x07;

            switch ($wireType) {
                case 0:
                    $this->readVarint($data, $offset);
                    break;
                case 1:
                    $offset += 8;
                    break;
                case 2:
                    $size    = $this->readVarint($data, $offset);
                    $offset += $size;
                    break;
                case 5:
                    $offset += 4;
                    break;
                default:
                    throw new InvalidMigrationDataException('Google Authenticator');
            }

            if ($offset > $length) {
                throw new InvalidMigrationDataException('Google Authenticator');
            }

            // Field number 1 of the Payload message holds the OtpParameters records
            if (($tag >> 3) === 1 && ++$records > $maxAccounts) {
                throw new MigrationLimitExceededException((string) $maxAccounts);
            }
        }
    }

    /**
     * Read a protobuf varint and move the offset after it.
     *
     * @throws InvalidMigrationDataException
     */
    protected function readVarint(string $data, int &$offset) : int
    {
        $length = strlen($data);
        $value  = 0;

        for ($shift = 0; $shift < 63; $shift += 7) {
            if ($offset >= $length) {
                throw new InvalidMigrationDataException('Google Authenticator');
            }

            $byte   = ord($data[$offset++]);
            $value |= ($byte & 0x7F) << $shift;

            if (($byte & 0x80) === 0) {
                return $value;
            }
        }

        throw new InvalidMigrationDataException('Google Authenticator');
    }

    /**
     * Encode into uppercase Base32
     *
     * @throws TypeError
     */
    protected function toBase32(string $str) : string
    {
        return Base32::encodeUpper($str);
    }
}
