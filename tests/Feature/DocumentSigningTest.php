<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use App\Support\Signing\SignatureVerifier;
use App\Support\Signing\Trust;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PNPKI document signing (TOR V5 1.12). Fixtures: tests/fixtures/signing (a throwaway test PKI shaped
 * like PNPKI, made by make_fixtures.py; no private keys kept). Signer C is revoked on the test CRL.
 */
class DocumentSigningTest extends TestCase
{
    use RefreshDatabase;

    private string $fx;
    private string $root;
    private OrgUnit $mepcom;
    private OrgUnit $mssc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        $this->travelTo(Carbon::parse('2026-12-08 09:00:00', 'Asia/Manila'));
        $this->fx = base_path('tests/fixtures/signing');
        if (str_contains((string) file_get_contents($this->fx . '/original.pdf'), "\r\n")) {
            $this->fail('tests/fixtures/signing was checked out with CRLF line endings, which breaks the signatures. '
                . 'Pull the .gitattributes fix, then delete the folder and run: git checkout -- tests/fixtures/signing');
        }
        $this->root = sys_get_temp_dir() . '/pcg-signing-test-' . bin2hex(random_bytes(4));
        config(['pcg.signing.root' => $this->root, 'pcg.signing.trust_bundle' => $this->fx . '/trust.pem',
            'pcg.signing.require_trusted' => true, 'pcg.signing.check_revocation' => true]);
        Trust::forget();
        File::deleteDirectory(storage_path('framework/cache/pcg-crl'));
        Http::preventStrayRequests();
        Http::fake(['crl.test-pnpki.invalid/*' => Http::response(file_get_contents($this->fx . '/individual.crl'))]);
        $this->mepcom = OrgUnit::where('code', 'MEPCOM')->first();
        $this->mssc = OrgUnit::where('code', 'MSSC')->first();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        File::deleteDirectory(storage_path('framework/cache/pcg-crl'));
        Trust::forget();
        parent::tearDown();
    }

    private function bytes(string $f): string
    {
        return file_get_contents($this->fx . '/' . $f);
    }

    private function pdf(string $f): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($f, $this->bytes($f));
    }

    private function admin(string $role = 'super_admin', ?OrgUnit $scope = null): array
    {
        return ['admin_logged_in' => true, 'admin_role' => $role] + ($scope ? ['admin_org_unit_id' => $scope->id] : []);
    }

    private function cert(string $file, string $name): int
    {
        $this->withSession($this->admin())->post('/admin/signing/certificates', [
            'name' => $name, 'certificate' => UploadedFile::fake()->createWithContent(str_replace('.pem', '.cer', $file), $this->bytes($file)),
        ])->assertSessionHas('success');

        return (int) DB::table('signing_certificates')->where('name', $name)->value('id');
    }

    private function document(array $certIds, string $file = 'original.pdf', ?OrgUnit $unit = null): object
    {
        $this->withSession($this->admin())->post('/admin/signing', [
            'title' => 'Special Order No. 123', 'reference' => 'SO-123', 'org_unit_id' => ($unit ?? $this->mepcom)->id,
            'file' => $this->pdf($file), 'signatory' => $certIds, 'role' => ['Prepared by', 'Approved by'],
        ])->assertRedirect();

        return DB::table('signing_documents')->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------------ the verifier

    public function test_pdf_signatures_are_verified_one_by_one()
    {
        $this->assertSame('none', SignatureVerifier::summary(SignatureVerifier::pdf($this->bytes('original.pdf')))['state']);

        $a = SignatureVerifier::pdf($this->bytes('signed-a.pdf'));
        $this->assertCount(1, $a);
        $this->assertSame(['valid', 'JUAN DELA CRUZ', true, 'good'], [$a[0]['state'], $a[0]['signer'], $a[0]['covers_whole_file'], $a[0]['revocation']]);
        $this->assertSame(['JUAN DELA CRUZ', 'Test PNPKI Individual CA', 'Test PNPKI Root CA'], $a[0]['chain']);

        $ab = SignatureVerifier::pdf($this->bytes('signed-ab.pdf'));
        $this->assertSame(['JUAN DELA CRUZ', 'MARIA SANTOS'], array_column($ab, 'signer'));
        $this->assertSame([false, true], array_column($ab, 'covers_whole_file'));
        $this->assertSame('valid', SignatureVerifier::summary($ab)['state']);
    }

    public function test_tampering_editing_strangers_and_revoked_certificates_are_caught()
    {
        $t = SignatureVerifier::pdf($this->bytes('signed-a-tampered.pdf'));
        $this->assertSame('invalid', $t[0]['state']);
        $this->assertFalse($t[0]['crypto_ok']);

        $e = SignatureVerifier::pdf($this->bytes('signed-a-edited.pdf'));
        $this->assertSame('valid', $e[0]['state']);                       // the signature itself is intact
        $this->assertSame('The file was changed after the last signature.', SignatureVerifier::summary($e)['headline']);

        $s = SignatureVerifier::pdf($this->bytes('signed-stranger.pdf'));
        $this->assertSame('untrusted', $s[0]['state']);
        $this->assertSame('untrusted', SignatureVerifier::summary($s)['state']);

        $c = SignatureVerifier::pdf($this->bytes('signed-c.pdf'));
        $this->assertSame(['invalid', 'revoked'], [$c[0]['state'], $c[0]['revocation']]);
        $this->assertStringContainsString('revoked on 2026-06-01', implode(' ', $c[0]['notes']));
    }

    public function test_detached_signatures_and_a_missing_trust_bundle()
    {
        $ok = SignatureVerifier::detached($this->bytes('sample.txt'), $this->bytes('sample.txt.p7s'));
        $this->assertSame(['valid', 'JUAN DELA CRUZ'], [$ok['state'], $ok['signer']]);
        $bad = SignatureVerifier::detached($this->bytes('sample.txt') . 'x', $this->bytes('sample.txt.p7s'));
        $this->assertSame('invalid', $bad['state']);

        config(['pcg.signing.trust_bundle' => $this->root . '/none.pem']);
        $a = SignatureVerifier::pdf($this->bytes('signed-a.pdf'));
        $this->assertSame('untrusted', $a[0]['state']);
        $this->assertStringContainsString('No PNPKI root certificate is installed', implode(' ', $a[0]['notes']));
    }

    public function test_revocation_lists_that_cannot_be_reached_or_are_forged_leave_revocation_unknown()
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['crl.test-pnpki.invalid/*' => Http::response('', 503)]);
        $a = SignatureVerifier::pdf($this->bytes('signed-a.pdf'));
        $this->assertSame(['valid', 'unknown'], [$a[0]['state'], $a[0]['revocation']]);
        $this->assertStringContainsString('could not be reached', implode(' ', $a[0]['notes']));

        // a CRL signed by someone else is not believed (here: the right bytes but checked against the wrong issuer)
        $this->expectException(\RuntimeException::class);
        Trust::parseCrl($this->bytes('individual.crl'), $this->bytes('root.pem'));
    }

    // ------------------------------------------------------------------ certificates

    public function test_only_public_pnpki_certificates_can_be_registered()
    {
        $this->cert('signer-a.cer', 'Juan Dela Cruz');                    // DER .cer
        $row = DB::table('signing_certificates')->first();
        $this->assertSame(openssl_x509_fingerprint($this->bytes('signer-a.pem'), 'sha256'), $row->fingerprint_sha256);
        $this->assertTrue((bool) $row->chain_trusted);
        $this->assertStringNotContainsString('PRIVATE', $row->certificate_pem);

        $post = fn (string $name, string $content) => $this->withSession($this->admin())->post('/admin/signing/certificates', [
            'name' => 'X', 'certificate' => UploadedFile::fake()->createWithContent($name, $content)]);
        $post('a.cer', $this->bytes('signer-a.cer'))->assertSessionHas('error', 'That certificate is already registered.');
        $post('s.pem', $this->bytes('stranger.pem'))->assertSessionHas('error', fn ($m) => str_contains($m, 'does not lead to the PNPKI'));
        $post('k.pem', "-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----\n")->assertSessionHas('error', fn ($m) => str_contains($m, 'private key'));
        $post('ca.pem', $this->bytes('root.pem'))->assertSessionHas('error', fn ($m) => str_contains($m, 'cannot sign'));
        $this->assertSame(1, DB::table('signing_certificates')->count());

        $this->withSession($this->admin('hr_admin'))->get('/admin/signing/certificates')->assertForbidden();
        $this->withSession($this->admin('hr_admin'))->get('/admin/signing/verify')->assertOk()->assertSee('Check any signed file');
        $this->withSession($this->admin())->get('/admin/signing/certificates')->assertOk()->assertSee('Juan Dela Cruz')->assertSee('Test PNPKI Root CA');
    }

    // ------------------------------------------------------------------ the workflow

    public function test_a_document_goes_round_two_signatories_in_order()
    {
        $a = $this->cert('signer-a.pem', 'Juan Dela Cruz');
        $b = $this->cert('signer-b.pem', 'Maria Santos');
        $this->withSession($this->admin('hr_admin'))->get('/admin/signing/new')->assertOk()->assertSee('Maria Santos');
        $doc = $this->document([$a, $b]);
        $this->assertSame(['in_progress', 1], [$doc->status, (int) $doc->current_version]);
        $this->assertSame(hash('sha256', $this->bytes('original.pdf')), $doc->original_sha256);
        $stored = DB::table('signing_versions')->where('document_id', $doc->id)->first();
        $this->assertStringNotContainsString('%PDF', (string) file_get_contents($this->root . '/' . substr($stored->file_path, strlen('signed-documents/'))));   // encrypted at rest

        $hr = $this->withSession($this->admin('hr_admin'));
        $up = fn (string $f) => $hr->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf($f)]);

        $up('signed-ab.pdf')->assertSessionHas('error', 'The file has more than one new signature. Each signatory signs in turn.');
        $up('signed-a-edited.pdf')->assertSessionHas('error', fn ($m) => str_contains($m, 'added to the file after the new signature'));
        $up('signed-c.pdf')->assertSessionHas('error', fn ($m) => str_contains($m, 'different certificate (CARLOS REVOKED)'));
        $up('signed-a-tampered.pdf')->assertSessionHas('error', fn ($m) => str_contains($m, 'not the current version'));
        $up('signed-a.pdf')->assertSessionHas('success', fn ($m) => str_contains($m, 'JUAN DELA CRUZ accepted'));
        $up('signed-a.pdf')->assertSessionHas('error', fn ($m) => str_contains($m, 'not the current version'));
        $up('signed-ab.pdf')->assertSessionHas('success', fn ($m) => str_contains($m, 'the document is complete'));

        $doc = DB::table('signing_documents')->find($doc->id);
        $this->assertSame(['completed', 3], [$doc->status, (int) $doc->current_version]);
        $steps = DB::table('signing_steps')->where('document_id', $doc->id)->orderBy('position')->get();
        $this->assertSame(['signed', 'signed'], $steps->pluck('status')->all());
        $this->assertSame('MARIA SANTOS', json_decode($steps[1]->signature_summary, true)['signer']);
        $this->assertSame(1, DB::table('admin_audit_logs')->where('action', 'signing.document_created')->count());
        $this->assertSame(2, DB::table('admin_audit_logs')->where('action', 'signing.signature_added')->count());
        $this->assertSame(5, DB::table('admin_audit_logs')->where('action', 'signing.upload_refused')->count());

        $hr->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf('signed-ab.pdf')])->assertSessionHas('error', 'This document is not waiting for signatures.');

        $page = $hr->get("/admin/signing/documents/{$doc->id}")->assertOk();
        $page->assertSee('Signed by all 2 signatories')->assertSee('All 2 signatures are valid');
        $dl = $hr->get("/admin/signing/documents/{$doc->id}/versions/3")->assertOk();
        $this->assertSame($this->bytes('signed-ab.pdf'), $dl->streamedContent());
    }

    public function test_the_wrong_signatory_and_a_changed_base_are_refused()
    {
        $a = $this->cert('signer-a.pem', 'Juan Dela Cruz');
        $b = $this->cert('signer-b.pem', 'Maria Santos');
        $doc = $this->document([$b, $a]);
        $this->withSession($this->admin('hr_admin'))->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf('signed-a.pdf')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'from the one registered for Maria Santos'));

        // the signed copy was made from another file than the one on record
        $doc2 = $this->document([$a], 'signed-stranger.pdf');
        $this->withSession($this->admin('hr_admin'))->post("/admin/signing/documents/{$doc2->id}/signed", ['file' => $this->pdf('signed-a.pdf')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'not the current version'));

        // a deactivated certificate stops the next step
        DB::table('signing_certificates')->where('id', $b)->update(['is_active' => false]);
        $this->withSession($this->admin('hr_admin'))->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf('signed-a.pdf')])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'was deactivated'));

        $this->withSession($this->admin('hr_admin'))->post("/admin/signing/documents/{$doc->id}/cancel", ['reason' => 'Wrong signatory'])->assertSessionHas('success');
        $this->assertSame('cancelled', DB::table('signing_documents')->find($doc->id)->status);
    }

    public function test_documents_follow_the_admin_scope_and_roles()
    {
        $a = $this->cert('signer-a.pem', 'Juan Dela Cruz');
        $doc = $this->document([$a], 'original.pdf', $this->mssc);

        $this->withSession($this->admin('hr_admin', $this->mssc))->get("/admin/signing/documents/{$doc->id}")->assertOk();
        $this->flushSession();
        $other = OrgUnit::create(['code' => 'TESTX', 'name' => 'Unrelated test unit', 'type' => 'unit', 'is_active' => true]);
        $this->withSession($this->admin('hr_admin', $other))->get("/admin/signing/documents/{$doc->id}")->assertNotFound();
        $this->withSession($this->admin('hr_admin', $other))->get('/admin/signing')->assertOk()->assertDontSee('Special Order No. 123');
        $this->flushSession();
        $this->withSession($this->admin('auditor'))->get('/admin/signing')->assertOk()->assertSee('Special Order No. 123');
        $this->withSession($this->admin('auditor'))->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf('signed-a.pdf')])->assertForbidden();
        $this->withSession($this->admin('adjutant'))->get('/admin/signing')->assertForbidden();
    }

    public function test_the_admin_checker_reads_any_signed_file_without_keeping_it()
    {
        $hr = $this->withSession($this->admin('hr_admin'));
        $hr->post('/admin/signing/verify', ['file' => $this->pdf('signed-ab.pdf')])->assertOk()->assertSee('All 2 signatures are valid')->assertSee('MARIA SANTOS');
        $hr->post('/admin/signing/verify', ['file' => $this->pdf('signed-a-tampered.pdf')])->assertOk()->assertSee('At least one signature is not valid');
        $hr->post('/admin/signing/verify', [
            'file' => UploadedFile::fake()->createWithContent('sample.txt', $this->bytes('sample.txt')),
            'signature' => UploadedFile::fake()->createWithContent('sample.txt.p7s', $this->bytes('sample.txt.p7s')),
        ])->assertOk()->assertSee('The signature is valid');
        $this->assertDirectoryDoesNotExist($this->root);
        $this->assertSame(3, DB::table('admin_audit_logs')->where('action', 'signing.file_checked')->count());
    }

    // ------------------------------------------------------------------ the public check

    public function test_anyone_with_the_code_can_check_their_copy()
    {
        $a = $this->cert('signer-a.pem', 'Juan Dela Cruz');
        $doc = $this->document([$a]);
        $this->withSession($this->admin('hr_admin'))->post("/admin/signing/documents/{$doc->id}/signed", ['file' => $this->pdf('signed-a.pdf')]);
        $this->flushSession();

        $this->get('/verify/document/' . $doc->code)->assertOk()->assertSee('Signed by all 1 signatory')->assertSee('Juan Dela Cruz')->assertSee('SO-123');
        $this->post('/verify/document/' . $doc->code, ['file' => $this->pdf('signed-a.pdf')])->assertOk()->assertSee('exactly the final signed document');
        $this->post('/verify/document/' . $doc->code, ['file' => $this->pdf('original.pdf')])->assertOk()->assertSee('version 1 of this document (before any signature)');
        $this->post('/verify/document/' . $doc->code, ['file' => $this->pdf('signed-a-tampered.pdf')])->assertOk()->assertSee('not a version of this document');
        $this->get('/verify/document/AAAA-BBBB-CCCC')->assertOk()->assertSee('No signed document has the code');
        $this->get('/verify/document?code=' . strtolower($doc->code))->assertOk()->assertSee('Juan Dela Cruz');

        DB::table('signing_documents')->where('id', $doc->id)->update(['status' => 'cancelled']);
        $this->get('/verify/document/' . $doc->code)->assertOk()->assertSee('No signed document has the code');
        $this->post('/verify/document/' . $doc->code, ['file' => $this->pdf('signed-a.pdf')])->assertNotFound();
    }
}
