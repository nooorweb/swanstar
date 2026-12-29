<?php
namespace ZEGO;

class ZegoServerAssistant {

    private static function makeNonce(){
        $nonce = rand();
        return $nonce;
    }
    private static function makeRandomIv($number = 16){
        $str = "0123456789abcdefghijklmnopqrstuvwxyz";

        $result = [];
        $strLen = strlen($str);
        for ($i = 0; $i < $number; $i++ ){
            $result[] = $str[rand(0,$strLen-1)];
        }
        return implode('',$result);
    }

    /**
     * Generate authentication token for communication with the ZEGO server based on the provided parameters.
     *
     * @param integer $appId Digital ID distributed by Zego, unique identifier for each developer
     * @param string $userId User ID
     * @param string $secret Secret key corresponding to appId provided by Zego, please keep it safe and do not disclose it
     * @param integer $effectiveTimeInSeconds The valid period of the token, in seconds
     * @param string $payload Business extended field, json string
     * @return ZegoAssistantToken Returns the token content. Before using, please check whether the code field is ZegoErrorCodes::success. The actual token content is saved in the token field.
     */
    public static function generateToken04($appId, $userId, $secret, $effectiveTimeInSeconds, $payload){
        $assistantToken = new ZegoAssistantToken();

        $assistantToken->code = ZegoErrorCodes::success;

        if ( $appId == 0 ) {
            $assistantToken->code = ZegoErrorCodes::appIDInvalid;
            $assistantToken->message = 'appID invalid';
            return $assistantToken;
        }

        if ($userId == "") {
            $assistantToken->code = ZegoErrorCodes::userIDInvalid;
            $assistantToken->message = 'userID invalid';
            return $assistantToken;
        }

        $keyLen = strlen($secret);

        if ($keyLen != 32) {
            $assistantToken->code = ZegoErrorCodes::secretInvalid;
            $assistantToken->message = 'secret must be a 32 byte string';
            return $assistantToken;
        }

        if ($effectiveTimeInSeconds <= 0) {
            $assistantToken->code = ZegoErrorCodes::effectiveTimeInSecondsInvalid;
            $assistantToken->message = 'effectiveTimeInSeconds invalid';
            return $assistantToken;
        }

        $forTestNoce = -626114709072274507;//9223372036854775807
        $forTestCreateTime = 1619769776;
        $forTestIv = "exn62lbokoa8n8jp";

        $testMode = false;

        // Zego rejects a token while ctime is still in the future vs its clock.
        // A server clock ~12–15 min fast left new logins with no voice until that gap elapsed.
        $now = time();
        $timestamp = $testMode ? $forTestCreateTime : ($now - 1800);
        $expireAt = $testMode ? ($timestamp + $effectiveTimeInSeconds) : ($now + $effectiveTimeInSeconds);

        $nonce = $testMode ? $forTestNoce : self::makeNonce();
        $data = [
            'app_id'   => $appId,
            'user_id'  => $userId,
            'nonce'    => $nonce,
            'ctime'    => $timestamp,
            'expire'   => $expireAt,
            'payload'  => $payload
        ];

        $cipher = 'aes-128-cbc';

        $plaintext = json_encode($data,JSON_BIGINT_AS_STRING);

        switch($keyLen){
            case 16:
                $cipher = 'aes-128-cbc';
            break;

            case 24:
                $cipher = 'aes-192-cbc';
            break;

            case 32:
                $cipher = 'aes-256-cbc';
            break;

            default:
                throw new Exception('secret length does not supported!');
            break;
        }

        $iv = $testMode ? $forTestIv : self::makeRandomIv();

        $encrypted = openssl_encrypt($plaintext, $cipher, $secret, OPENSSL_RAW_DATA, $iv);

        $packData = [
            strlen($iv),
            $iv,
            strlen($encrypted),
            $encrypted
        ];

        $binary = pack('J',$data['expire']);
        $binary .= pack('na*na*', ...$packData);

        $assistantToken->token = '04'.base64_encode($binary);
        return $assistantToken;
    }
}
