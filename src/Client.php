<?php
declare(strict_types=1);

namespace Redsys;

use Psr\Http\Message\ResponseInterface;
use Redsys\Dto\Envelope;
use SDKClient\{ContentType, Methods};
use SDKClient\Serializers\JsonSerializer;
use SDKRuntime\{ApiClient, ApiException, Connector};

/** REST operations for one merchant. Each instance owns its connection. */
class Client
{
    use ApiClient;

    /** @var array<string, string> */
    protected const array SERVERS = [
        'dev' => 'https://sis-d.redsys.es',
        'integration' => 'https://sis-i.redsys.es:25443',
        'test' => 'https://sis-t.redsys.es:25443',
        'live' => 'https://sis.redsys.es',
    ];

    final public function __construct(private readonly Connector $configuration) {}

    public static function connect(Connector|string $configuration): static
    {
        return new static(is_string($configuration) ? new Connector($configuration) : $configuration);
    }

    public static function serverUrl(int|string $server = 0): string
    {
        $servers = is_int($server) ? array_values(static::SERVERS) : static::SERVERS;
        return $servers[$server] ?? throw new \InvalidArgumentException("Unknown Redsys server: $server");
    }

    /** Ask which verification the card needs before payment. */
    public function init(Envelope $request): Envelope
    {
        return $this->post('/sis/rest/iniciaPeticionREST', $request);
    }

    /** Carry out an operation. */
    public function treat(Envelope $request): Envelope
    {
        return $this->post('/sis/rest/trataPeticionREST', $request);
    }

    private function post(string $uri, Envelope $request): Envelope
    {
        /** @var ResponseInterface $response */
        $response = self::call(
            Methods::POST,
            $uri,
            [200 => ResponseInterface::class],
            body: $request,
            contentType: ContentType::JSON,
            connector: $this->configuration,
        );

        // Both endpoints send a JSON envelope, even when Redsys labels it text/plain.
        try {
            $data = JsonSerializer::deserialize($response->getBody());
            if (!$data instanceof \stdClass) {
                throw new \JsonException('Expected an object.');
            }
            return Envelope::hydrate($data);
        } catch (\JsonException | \TypeError $error) {
            throw new ApiException('Invalid Redsys envelope.', $response, previous: $error);
        }
    }
}
