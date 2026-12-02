<?php

namespace App\Services;

use RuntimeException;
use SoapClient;
use stdClass;
use Throwable;

/**
 * Minimální klient skautISu založený na protokolu knihovny skaut/Skautis:
 * přihlášení přesměrováním na Login/?appid=…, návrat POSTem (skautIS_Token, skautIS_IDRole,
 * skautIS_IDUnit, skautIS_DateLogout) a SOAP volání s ID_Application a ID_Login.
 */
class SkautisClient
{
    /** @var array<string, SoapClient> */
    private array $clients = [];

    public function __construct(private readonly string $appId, private readonly bool $testMode)
    {
        if ($appId === '') {
            throw new RuntimeException('Není nastaveno ID aplikace skautIS (skautis_app_id).');
        }
        if (! extension_loaded('soap')) {
            throw new RuntimeException('PHP rozšíření SOAP není zapnuto.');
        }
    }

    public function baseUrl(): string
    {
        return $this->testMode ? 'https://test-is.skaut.cz/' : 'https://is.skaut.cz/';
    }

    public function loginUrl(string $returnUrl): string
    {
        return $this->baseUrl().'Login/?'.http_build_query(['appid' => $this->appId, 'ReturnUrl' => $returnUrl], '', '&');
    }

    public function logoutUrl(string $token): string
    {
        return $this->baseUrl().'Login/LogOut.aspx?'.http_build_query(['appid' => $this->appId, 'token' => $token], '', '&');
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{token: string, role_id: ?int, unit_id: ?int, logout_at: ?int}
     */
    public static function parseLoginData(array $post): array
    {
        $token = trim((string) ($post['skautIS_Token'] ?? ''));
        if (! preg_match('/^[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$/', $token)) {
            throw new RuntimeException('Skautis nevrátil platný přihlašovací token.');
        }

        $logout = null;
        $date = \DateTimeImmutable::createFromFormat('j. n. Y H:i:s', trim((string) ($post['skautIS_DateLogout'] ?? '')));
        if ($date) {
            $logout = $date->getTimestamp();
        }

        $int = static fn (string $key): ?int => ctype_digit((string) ($post[$key] ?? '')) ? (int) $post[$key] : null;

        return ['token' => $token, 'role_id' => $int('skautIS_IDRole'), 'unit_id' => $int('skautIS_IDUnit'), 'logout_at' => $logout];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function call(string $service, string $method, array $arguments, string $token): mixed
    {
        $method = ucfirst($method);
        try {
            $arguments += ['ID_Application' => $this->appId, 'ID_Login' => $token];
            $result = $this->client($service)->__soapCall($method, [[lcfirst($method).'Input' => $arguments]]);
        } catch (Throwable $exception) {
            $sent = $arguments;
            if (isset($sent['ID_Login'])) {
                $sent['ID_Login'] = substr((string) $sent['ID_Login'], 0, 8).'…';
            }
            $detail = $service.'/'.$method.' '.json_encode($sent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            throw new RuntimeException('Volání skautISu selhalo: '.$exception->getMessage().' [odesláno: '.$detail.']', 0, $exception);
        }

        return $this->parse($method, $result);
    }

    private function client(string $service): SoapClient
    {
        if (! isset($this->clients[$service])) {
            $this->clients[$service] = new SoapClient(
                $this->baseUrl().'JunakWebservice/'.rawurlencode($service).'.asmx?WSDL',
                [
                    'soap_version' => SOAP_1_2,
                    'encoding' => 'utf-8',
                    'exceptions' => true,
                    'cache_wsdl' => WSDL_CACHE_BOTH,
                    'compression' => SOAP_COMPRESSION_ACCEPT | SOAP_COMPRESSION_GZIP,
                    'connection_timeout' => 10,
                    'user_agent' => 'strediskova-rada',
                    'stream_context' => stream_context_create([
                        'ssl' => ['crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT],
                    ]),
                ]
            );
        }

        return $this->clients[$service];
    }

    private function parse(string $method, mixed $response): mixed
    {
        if (! $response instanceof stdClass || (array) $response === []) {
            return null;
        }

        $result = $response->{$method.'Result'} ?? null;
        if (! $result instanceof stdClass) {
            return $result;
        }

        $output = $result->{$method.'Output'} ?? null;
        if ($output === null) {
            return (array) $result === [] ? [] : $result;
        }

        return is_array($output) ? $output : [$output];
    }
}
