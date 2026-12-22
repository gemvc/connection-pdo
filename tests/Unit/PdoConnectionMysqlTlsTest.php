<?php

declare(strict_types=1);

namespace Gemvc\Database\Connection\Pdo\Tests\Unit;

use Gemvc\Database\Connection\Pdo\PdoConnection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Unit tests for MySQL TLS CA configuration and PDO SSL attributes.
 *
 * @covers \Gemvc\Database\Connection\Pdo\PdoConnection
 */
class PdoConnectionMysqlTlsTest extends TestCase
{
    private ?string $caFile = null;

    /** @var list<string> */
    private array $envKeys = [
        'DB_DRIVER',
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASSWORD',
        'DB_PERSISTENT_CONNECTIONS',
        'DB_SSLMODE',
        'DB_SSL_CA',
        'DB_SSL_VERIFY_SERVER_CERT',
        'APP_ENV',
    ];

    protected function setUp(): void
    {
        PdoConnection::resetInstance();

        $_ENV['DB_DRIVER'] = 'sqlite';
        $_ENV['DB_NAME'] = ':memory:';
        $_ENV['DB_PERSISTENT_CONNECTIONS'] = '0';
        $_ENV['APP_ENV'] = 'test';
        unset($_ENV['DB_SSL_CA'], $_ENV['DB_SSL_VERIFY_SERVER_CERT'], $_ENV['DB_SSLMODE']);
    }

    protected function tearDown(): void
    {
        PdoConnection::resetInstance();

        foreach ($this->envKeys as $key) {
            unset($_ENV[$key]);
        }

        if ($this->caFile !== null && is_file($this->caFile)) {
            chmod($this->caFile, 0644);
            unlink($this->caFile);
        }
        $this->caFile = null;
    }

    public function testDefaultConfigHasEmptySslCa(): void
    {
        $manager = PdoConnection::getInstance();
        $config = $this->buildConfig($manager);

        $this->assertSame('', $config['ssl_ca']);
        $this->assertTrue($config['ssl_verify_server_cert']);
    }

    public function testMysqlOptionsOmitSslAttributesWhenSslCaUnset(): void
    {
        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_NAME'] = 'gemvc_db';

        $manager = PdoConnection::getInstance();
        $options = $this->buildPdoOptions($manager, 'mysql');

        $this->assertArrayNotHasKey($this->mysqlSslCaAttr(), $options);
        $this->assertArrayNotHasKey($this->mysqlSslVerifyAttr(), $options);
    }

    public function testSslCaAndVerifyFlagFromEnvironment(): void
    {
        $caFile = $this->createCaFile();

        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_SSL_CA'] = $caFile;
        $_ENV['DB_SSL_VERIFY_SERVER_CERT'] = '0';

        $manager = PdoConnection::getInstance();
        $config = $this->buildConfig($manager);

        $this->assertSame($caFile, $config['ssl_ca']);
        $this->assertFalse($config['ssl_verify_server_cert']);
    }

    public function testSetConfigPopulatesSslCaAndVerifyFlag(): void
    {
        $caFile = $this->createCaFile();
        $manager = PdoConnection::getInstance();
        $manager->setConfig([
            'driver' => 'mysql',
            'ssl_ca' => $caFile,
            'ssl_verify_server_cert' => false,
        ]);

        $config = $this->overriddenConfig($manager);
        $this->assertSame($caFile, $config['ssl_ca']);
        $this->assertFalse($config['ssl_verify_server_cert']);
    }

    public function testResetConfigRestoresSslSettingsFromEnvironment(): void
    {
        $caFile = $this->createCaFile();
        $_ENV['DB_SSL_CA'] = $caFile;
        $_ENV['DB_SSL_VERIFY_SERVER_CERT'] = '1';

        PdoConnection::resetInstance();
        $manager = PdoConnection::getInstance();
        $manager->setConfig([
            'driver' => 'mysql',
            'ssl_ca' => '/tmp/override-ca.pem',
            'ssl_verify_server_cert' => false,
        ]);

        $manager->resetConfig();
        $config = $this->currentConfig($manager);

        $this->assertSame($caFile, $config['ssl_ca']);
        $this->assertTrue($config['ssl_verify_server_cert']);
        $this->assertNull($this->overriddenConfigOrNull($manager));
    }

    public function testMissingSslCaFailsClosedWithoutPlaintextFallback(): void
    {
        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_NAME'] = 'gemvc_db';
        $_ENV['DB_USER'] = 'tls_user';
        $_ENV['DB_PASSWORD'] = 'tls_secret_password';
        $_ENV['DB_SSL_CA'] = sys_get_temp_dir() . '/connection-pdo-missing-ca.pem';
        $_ENV['DB_PERSISTENT_CONNECTIONS'] = '0';

        $manager = PdoConnection::getInstance();
        $connection = $manager->getConnection('mysql_tls');

        $this->assertNull($connection);
        $error = $manager->getError();
        $this->assertNotNull($error);
        $this->assertStringContainsString('MySQL TLS CA file is missing or unreadable', $error);
        $this->assertStringNotContainsString('tls_secret_password', $error);
        $this->assertStringNotContainsString('tls_user', $error);

        $stats = $manager->getPoolStats();
        $encodedStats = json_encode($stats);
        $this->assertIsString($encodedStats);
        $this->assertStringNotContainsString('tls_secret_password', $encodedStats);
        $this->assertSame(0, $stats['cached_connections']);
    }

    public function testUnreadableSslCaFailsClosed(): void
    {
        $caFile = $this->createCaFile();
        chmod($caFile, 0000);

        if (is_readable($caFile)) {
            $this->markTestSkipped('Current user can still read a mode 0000 CA file');
        }

        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_SSL_CA'] = $caFile;
        $_ENV['DB_PASSWORD'] = 'unreadable_ca_secret';

        $manager = PdoConnection::getInstance();
        $connection = $manager->getConnection();

        $this->assertNull($connection);
        $error = $manager->getError();
        $this->assertNotNull($error);
        $this->assertStringContainsString('MySQL TLS CA file is missing or unreadable', $error);
        $this->assertStringNotContainsString('unreadable_ca_secret', $error);
    }

    public function testReadableSslCaEnablesVerificationByDefault(): void
    {
        $caFile = $this->createCaFile();

        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_SSL_CA'] = $caFile;

        $manager = PdoConnection::getInstance();
        $options = $this->buildPdoOptions($manager, 'mysql');

        $this->assertSame($caFile, $options[$this->mysqlSslCaAttr()]);
        $this->assertTrue($options[$this->mysqlSslVerifyAttr()]);
    }

    public function testReadableSslCaHonorsExplicitVerifyDisableFromSetConfig(): void
    {
        $caFile = $this->createCaFile();
        $manager = PdoConnection::getInstance();
        $manager->setConfig([
            'driver' => 'mysql',
            'ssl_ca' => $caFile,
            'ssl_verify_server_cert' => false,
        ]);

        $options = $this->buildPdoOptions($manager, 'mysql');

        $this->assertSame($caFile, $options[$this->mysqlSslCaAttr()]);
        $this->assertFalse($options[$this->mysqlSslVerifyAttr()]);
    }

    public function testReadableSslCaHonorsExplicitVerifyDisableFromEnvironment(): void
    {
        $caFile = $this->createCaFile();

        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'mysql';
        $_ENV['DB_SSL_CA'] = $caFile;
        $_ENV['DB_SSL_VERIFY_SERVER_CERT'] = 'false';

        $manager = PdoConnection::getInstance();
        $options = $this->buildPdoOptions($manager, 'mysql');

        $this->assertSame($caFile, $options[$this->mysqlSslCaAttr()]);
        $this->assertFalse($options[$this->mysqlSslVerifyAttr()]);
    }

    public function testSqliteIgnoresSslCa(): void
    {
        $_ENV['DB_SSL_CA'] = sys_get_temp_dir() . '/connection-pdo-missing-ca.pem';
        PdoConnection::resetInstance();

        $manager = PdoConnection::getInstance();
        $connection = $manager->getConnection();

        $this->assertNotNull($connection);
        $this->assertNull($manager->getError());

        $options = $this->buildPdoOptions($manager, 'sqlite');
        $this->assertArrayNotHasKey($this->mysqlSslCaAttr(), $options);
        $this->assertArrayNotHasKey($this->mysqlSslVerifyAttr(), $options);
    }

    public function testPostgresIgnoresSslCaAndKeepsSslmodeDsn(): void
    {
        PdoConnection::resetInstance();
        $_ENV['DB_DRIVER'] = 'pgsql';
        $_ENV['DB_HOST'] = 'pg-host';
        $_ENV['DB_NAME'] = 'pg_db';
        $_ENV['DB_SSLMODE'] = 'verify-full';
        $_ENV['DB_SSL_CA'] = sys_get_temp_dir() . '/connection-pdo-missing-ca.pem';

        $manager = PdoConnection::getInstance();
        $dsn = $this->getDsn($manager);

        $this->assertStringContainsString('sslmode=verify-full', $dsn);
        $this->assertStringNotContainsString('ssl_ca', $dsn);
        $this->assertStringNotContainsString('connection-pdo-missing-ca.pem', $dsn);

        $options = $this->buildPdoOptions($manager, 'pgsql');
        $this->assertArrayNotHasKey($this->mysqlSslCaAttr(), $options);
        $this->assertArrayNotHasKey($this->mysqlSslVerifyAttr(), $options);
    }

    private function createCaFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pdo-ca-');
        $this->assertNotFalse($path);
        file_put_contents($path, "-----BEGIN CERTIFICATE-----\nTEST\n-----END CERTIFICATE-----\n");
        $this->caFile = $path;

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildConfig(PdoConnection $manager): array
    {
        $reflection = new ReflectionClass(PdoConnection::class);
        $method = $reflection->getMethod('buildDatabaseConfig');
        /** @var array<string, mixed> $config */
        $config = $method->invoke($manager);

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    private function currentConfig(PdoConnection $manager): array
    {
        $reflection = new ReflectionClass(PdoConnection::class);
        $property = $reflection->getProperty('config');
        /** @var array<string, mixed> $config */
        $config = $property->getValue($manager);

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    private function overriddenConfig(PdoConnection $manager): array
    {
        $config = $this->overriddenConfigOrNull($manager);
        $this->assertIsArray($config);

        return $config;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function overriddenConfigOrNull(PdoConnection $manager): ?array
    {
        $reflection = new ReflectionClass(PdoConnection::class);
        $property = $reflection->getProperty('overriddenConfig');
        /** @var array<string, mixed>|null $config */
        $config = $property->getValue($manager);

        return $config;
    }

    /**
     * @return array<int, mixed>
     */
    private function buildPdoOptions(PdoConnection $manager, string $driver): array
    {
        $reflection = new ReflectionClass(PdoConnection::class);
        $method = $reflection->getMethod('buildPdoOptions');
        /** @var array<int, mixed> $options */
        $options = $method->invoke($manager, $driver);

        return $options;
    }

    private function getDsn(PdoConnection $manager): string
    {
        $reflection = new ReflectionClass(PdoConnection::class);
        $method = $reflection->getMethod('getDsn');
        $dsn = $method->invoke($manager);
        $this->assertIsString($dsn);

        return $dsn;
    }

    private function mysqlSslCaAttr(): int
    {
        return $this->mysqlAttr('ATTR_SSL_CA', 'MYSQL_ATTR_SSL_CA');
    }

    private function mysqlSslVerifyAttr(): int
    {
        return $this->mysqlAttr('ATTR_SSL_VERIFY_SERVER_CERT', 'MYSQL_ATTR_SSL_VERIFY_SERVER_CERT');
    }

    private function mysqlAttr(string $pdoMysqlConst, string $legacyConst): int
    {
        if (\PHP_VERSION_ID >= 80500 && \class_exists('Pdo\\Mysql')) {
            $value = \constant('Pdo\\Mysql::' . $pdoMysqlConst);
            if (is_int($value)) {
                return $value;
            }
        }

        $legacy = \constant('PDO::' . $legacyConst);
        $this->assertIsInt($legacy);

        return $legacy;
    }
}
