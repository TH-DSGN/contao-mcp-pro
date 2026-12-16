<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Config\McpConfig;
use ThDsgn\ContaoMcpBundle\License\LicenseClient;
use ThDsgn\ContaoMcpBundle\License\LicenseGateInterface;
use ThDsgn\ContaoMcpBundle\License\LicenseManager;
use ThDsgn\ContaoMcpBundle\License\LicenseStorage;
use ThDsgn\ContaoMcpBundle\License\PublicKeyring;
use ThDsgn\ContaoMcpBundle\License\SignedLicenseGate;
use ThDsgn\ContaoMcpBundle\License\StoredLicense;
use ThDsgn\ContaoMcpBundle\License\TokenVerifier;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;

/**
 * Checks the wired license gate, then runs the gate against tokens signed with a
 * key pair generated for this run, in a temporary directory with a mocked license
 * server. The real var/mcp/license.json is never touched.
 */
final class LicenseSmokeSection implements SmokeSectionInterface
{
    public function __construct(private readonly LicenseGateInterface $gate)
    {
    }

    public function getName(): string
    {
        return 'license';
    }

    public function run(SmokeRunner $runner): void
    {
        $runner->assert($this->gate instanceof SignedLicenseGate, 'the signed license gate is active');

        $info = $runner->call('site_info');
        $runner->assert(($info->data['license']['state'] ?? null) === $this->gate->status()->state, 'site_info reports the license state');

        $dir = sys_get_temp_dir().'/contao-mcp-license-smoke-'.bin2hex(random_bytes(4));
        $pair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($pair);
        $verifier = new TokenVerifier(new PublicKeyring(['smoke' => base64_encode(sodium_crypto_sign_publickey($pair))]));
        $now = time();

        $sign = static function (array $payload) use ($secretKey): string {
            $message = 'cmcp1.smoke.'.TokenVerifier::base64UrlEncode((string) json_encode($payload));

            return $message.'.'.TokenVerifier::base64UrlEncode(sodium_crypto_sign_detached($message, $secretKey));
        };

        try {
            (new ConfigRepository($dir))->save(new McpConfig(configured: true, backendUrl: 'https://www.smoke-test.example'));

            $storage = new LicenseStorage($dir);
            $instanceId = $storage->instanceId();

            $payload = ['lic' => 'lic_SMOKE', 'iid' => $instanceId, 'dom' => 'smoke-test.example', 'st' => 'trial', 'plan' => null, 'iat' => $now, 'until' => $now + 2 * 86400, 'exp' => $now + 2 * 86400];
            $refreshed = $sign(['st' => 'active', 'plan' => 'monthly', 'until' => $now + 30 * 86400, 'exp' => $now + 35 * 86400] + $payload);
            $client = new LicenseClient(new MockHttpClient(new MockResponse((string) json_encode(['token' => $refreshed]))), 'https://license.smoke-test.example/api/license/v1');
            $gate = new SignedLicenseGate(new ConfigRepository($dir), $storage, $verifier, $client);

            $runner->assert(!$gate->isActive() && 'unlicensed' === $gate->status()->state, 'without a token the gate is closed');

            $ping = (new ToolExecutor($gate))->execute($runner->registry->get('ping'), [], $runner->context);
            $runner->assert($ping->isError && 'license_inactive' === ($ping->data['error'] ?? null), 'tools answer license_inactive without a license');

            $storage->save($storage->load()
                ->with(['token' => $sign($payload), 'instance_secret' => 'smoke-secret', 'license_id' => 'lic_SMOKE']));

            $runner->assert($gate->isActive() && 'trial' === $gate->status()->state, 'a signed trial token opens the gate');
            $runner->assert(null !== $gate->status()->message, 'the trial reminder shows in the last three days');

            $ping = (new ToolExecutor($gate))->execute($runner->registry->get('ping'), [], $runner->context);
            $runner->assert(!$ping->isError, 'tools run with a valid license');

            $result = (new LicenseManager($storage, $client, $verifier, $gate))->refresh(0);
            $runner->assert($result->success && 'active' === $gate->status()->state, 'refresh stores the token after the purchase');

            $storage->save($storage->load()
                ->with(['token' => $sign(['dom' => 'other.example'] + $payload)]));

            $runner->assert(!$gate->isActive(), 'a token for another domain is rejected');

            $storage->save(new StoredLicense(instanceId: $instanceId, token: $sign(['exp' => $now - 1] + $payload)));
            $runner->assert(!$gate->isActive() && 'expired' === $gate->status()->state, 'an expired token closes the gate');
        } finally {
            (new Filesystem())->remove($dir);
        }
    }
}
