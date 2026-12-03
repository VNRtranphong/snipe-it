<?php

namespace Tests\Unit\MaintenanceForms;

use App\Services\MaintenanceForms\CertificateImportService;
use Tests\TestCase;

/**
 * Pure parsing logic behind the "Nạp file certificate" screen: brand/model and
 * serial detection, thumbprint formatting, and reading a real device cert.
 */
class CertificateImportServiceTest extends TestCase
{
    public function test_model_of_recognises_brands(): void
    {
        $this->assertSame('SA2100', CertificateImportService::modelOf('MD FM SM SPB.A58015.SA2100.SERVERS.PRODUCTS.CA.GDC-TECH.COM'));
        $this->assertSame('IMS3000', CertificateImportService::modelOf('SPB MD FM SM.Dolby-IMS3000_CID1002_SMPTE-386268'));
        $this->assertSame('ICMP', CertificateImportService::modelOf('SM PR.Barco-ICMP.9731518983'));
        $this->assertSame('IMB', CertificateImportService::modelOf('LE SPB MD FM SM.IMB_MPEG-261682.MXFi.DOLPHIN.DC2.INTEROP'));
    }

    public function test_colons_formats_thumbprint(): void
    {
        $this->assertSame('AB:CD:EF', CertificateImportService::colons('abcdef'));
        $this->assertSame('', CertificateImportService::colons(''));
    }

    public function test_serial_candidates_extract_device_serial(): void
    {
        $this->assertContains('A58015', CertificateImportService::serialCandidates('MD FM SM SPB.A58015.SA2100.SERVERS.PRODUCTS.CA.GDC-TECH.COM'));
        $this->assertContains('9731518983', CertificateImportService::serialCandidates('SM PR.Barco-ICMP.9731518983'));
        $this->assertContains('261682', CertificateImportService::serialCandidates('LE SPB MD FM SM.IMB-261682.DC.DOLPHIN.DC2.SMPTE'));
    }

    public function test_parse_reads_leaf_certificate(): void
    {
        $certs = CertificateImportService::parse(self::GDC_A58015_PEM);

        $this->assertCount(1, $certs, 'A single leaf certificate should yield one entry');
        $this->assertContains('A58015', $certs[0]['serials']);
        $this->assertSame('2027-04-02', $certs[0]['not_after']->format('Y-m-d'));
        $this->assertNotSame('', $certs[0]['sha256']);
    }

    private const GDC_A58015_PEM = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIEdTCCA12gAwIBAgIDA27vMA0GCSqGSIb3DQEBCwUAMIGOMSUwIwYDVQQuExxS
ZEdQdlBOS2g2OFk2bEh0Mm5TcU9YQmV3cUU9MRgwFgYDVQQLEw9DQS5HREMtVEVD
SC5DT00xGDAWBgNVBAoTD0NBLkdEQy1URUNILkNPTTExMC8GA1UEAxMoLlNBMjEw
MC5TRVJWRVJTLlBST0RVQ1RTLkNBLkdEQy1URUNILkNPTTAeFw0xNzA0MDQwODIw
NDBaFw0yNzA0MDIwODIwNDBaMIGkMSUwIwYDVQQuExxGUUtHMDFHTldpTEFlSXda
NzlEaUxxNmkwZGs9MRgwFgYDVQQLEw9DQS5HREMtVEVDSC5DT00xGDAWBgNVBAoT
D0NBLkdEQy1URUNILkNPTTFHMEUGA1UEAxM+TEUgTUQgRk0gU00gU1BCLkE1ODAx
NS5TQTIxMDAuU0VSVkVSUy5QUk9EVUNUUy5DQS5HREMtVEVDSC5DT00wggEiMA0G
CSqGSIb3DQEBAQUAA4IBDwAwggEKAoIBAQCyX/xrw8Ut0lxiGunbCMAQ96YGRppK
zUKOA4sPNOtAdgbHaVddX7BOxdBFNg6MFFWIs+r84JGFNumQ4W+6U+jszKREROxe
EfPxDt8wQed5In1cefIB7s9SWDrYNPoSnfJUO7j/+bUFttWB9LhWaBDOidj6aWZG
bKmp0zdfUYilOTtRxNnazppHTeRG33og07ayr2cBEDFguXxk9KjyF/9h3dJWqezp
tSePpQeljO8R3x/E0XZxGHKdD9VcE13s53LFQ86vePsnbfqDiOtuSmOiW1oRXCFX
MsmaznI8bb5Uy+BzGdl7DImlA8w3k9ueg6ow0eK3ZlcyJ0r/dlVQU2qFAgMBAAGj
gcMwgcAwDgYDVR0PAQH/BAQDAgWgMAwGA1UdEwEB/wQCMAAwgZ8GA1UdIwSBlzCB
lKGBjaSBijCBhzElMCMGA1UELhMcUWRIRlZzbk1ud2ZJQ0c1OWg3MDlxRy9BdDk4
PTEYMBYGA1UECxMPQ0EuR0RDLVRFQ0guQ09NMRgwFgYDVQQKEw9DQS5HREMtVEVD
SC5DT00xKjAoBgNVBAMTIS5TRVJWRVJTLlBST0RVQ1RTLkNBLkdEQy1URUNILkNP
TYICBCUwDQYJKoZIhvcNAQELBQADggEBAHmVeJc+D2hqWPDliyU+sZNTLGSBmPK1
egj+t8X0AuAOTABOWTmNUrUd3E3LM9A0p8YsRdeQ1KgvGUbWgBoq8d5/PRJHPAaj
6+56XeOQkLhQm064JULrT4Z0VNq4/iN/k14e3kh0jzaKah3tgZ6noziAp42TU3XE
T4FTH9ZaLjQmITuTiyPHJxyw6QuaprkHesMoCncq4a4t+TNQn5kzdYkpR7+WPFkL
cYrSOXCZOjk8+ce1eOEA1ZMOT1YyYgFC51H0lab85kA1ODDw38uxcbUkGQ1OCeiJ
nje21PYvgbEITU67R+P3GHVrwsgo4bK24Is3vSd1Il0aq82W4C9Nk3A=
-----END CERTIFICATE-----
PEM;
}
