<?php

namespace App\Http\Controllers;

use App\Models\OrgUnit;
use App\Services\OrgScope;
use App\Support\AdminAudit;
use App\Support\SecureFiles;
use App\Support\Signing\DocumentSigning;
use App\Support\Signing\SignatureVerifier;
use App\Support\Signing\SigningRefused;
use App\Support\Signing\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PNPKI document signing (TOR V5 1.12, docs/DIGITAL_SIGNATURES.md): documents going round their
 * signatories (signing.view / signing.manage, scoped by the document's unit through OrgScope),
 * signatories' public certificates (signing.certificates), a checker for any signed file, and the
 * public check page behind each document's code.
 */
class DocumentSigningController extends Controller
{
    public function __construct(private OrgScope $scope)
    {
    }

    private function ready(): void
    {
        abort_unless(DocumentSigning::ready(), 503, 'Document signing is not set up yet: run php artisan migrate.');
    }

    private function unitOptions()
    {
        return OrgUnit::flatTree()->filter(fn ($u) => $u->is_active && $this->scope->canUseUnit($u->id))->values();
    }

    private function doc(int $id): object
    {
        $this->ready();
        $doc = DB::table('signing_documents')->find($id);
        abort_unless($doc && $this->inScope($doc), 404);

        return $doc;
    }

    private function inScope(object $doc): bool
    {
        $units = $this->scope->unitIds();

        return $units === null || ($doc->org_unit_id && in_array((int) $doc->org_unit_id, $units, true));
    }

    private function maxKb(): int
    {
        return max(512, (int) config('pcg.signing.max_kb', 20480));
    }

    // ------------------------------------------------------------------ documents

    public function index(Request $request)
    {
        $this->ready();
        $status = $request->validate(['status' => 'nullable|in:in_progress,completed,cancelled'])['status'] ?? null;
        $q = DB::table('signing_documents');
        $units = $this->scope->unitIds();
        if ($units !== null) {
            $q->whereIn('org_unit_id', $units ?: [0]);
        }
        $counts = (clone $q)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $docs = $q->when($status, fn ($x) => $x->where('status', $status))->orderByDesc('id')->limit(300)->get();
        $steps = DB::table('signing_steps as s')->join('signing_certificates as c', 'c.id', '=', 's.certificate_id')
            ->whereIn('s.document_id', $docs->pluck('id')->all() ?: [0])->orderBy('s.position')
            ->get(['s.document_id', 's.status', 'c.name'])->groupBy('document_id');
        $units = OrgUnit::whereIn('id', $docs->pluck('org_unit_id')->filter()->unique()->all() ?: [0])->pluck('code', 'id');

        return view('admin.signing.index', compact('docs', 'steps', 'counts', 'status', 'units') + ['trustInstalled' => Trust::bundleInstalled()]);
    }

    public function create()
    {
        $this->ready();
        $certificates = DB::table('signing_certificates')->where('is_active', true)->orderBy('name')->get();

        return view('admin.signing.create', ['certificates' => $certificates, 'units' => $this->unitOptions(), 'maxKb' => $this->maxKb()]);
    }

    public function store(Request $request)
    {
        $this->ready();
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'reference' => 'nullable|string|max:100',
            'org_unit_id' => 'required|integer',
            'file' => 'required|file|mimes:pdf|mimetypes:application/pdf|max:' . $this->maxKb(),
            'signatory' => 'required|array|min:1|max:10',
            'signatory.*' => 'nullable|integer',
            'role' => 'nullable|array',
            'role.*' => 'nullable|string|max:150',
        ]);
        abort_unless($this->scope->canUseUnit((int) $data['org_unit_id']), 404);
        $steps = [];
        foreach ($data['signatory'] as $i => $certId) {
            if ($certId) {
                $steps[] = ['certificate_id' => (int) $certId, 'role_label' => trim((string) ($data['role'][$i] ?? '')) ?: null];
            }
        }
        try {
            $id = DocumentSigning::create($data['title'], $data['reference'] ?? null, (int) $data['org_unit_id'],
                (string) file_get_contents($request->file('file')->getRealPath()), $steps, session('admin_user_id'));
        } catch (SigningRefused $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AdminAudit::record('signing.document_created', 'signing_document:' . $id, ['signatories' => count($steps)]);

        return redirect()->route('admin.signing.show', $id)->with('success', 'Document added. Download it and send it to the first signatory.');
    }

    public function show(int $document)
    {
        $doc = $this->doc($document);
        $steps = DB::table('signing_steps as s')->join('signing_certificates as c', 'c.id', '=', 's.certificate_id')
            ->where('s.document_id', $doc->id)->orderBy('s.position')
            ->get(['s.*', 'c.name', 'c.position_title', 'c.issuer', 'c.serial', 'c.is_active as cert_active']);
        $versions = DB::table('signing_versions')->where('document_id', $doc->id)->orderBy('version_no')->get();
        try {
            $sigs = SignatureVerifier::pdf(DocumentSigning::currentBytes($doc));
        } catch (\Throwable $e) {
            $sigs = null;
        }
        $unit = $doc->org_unit_id ? OrgUnit::find($doc->org_unit_id) : null;

        return view('admin.signing.show', [
            'doc' => $doc, 'steps' => $steps, 'versions' => $versions, 'sigs' => $sigs,
            'summary' => $sigs === null ? null : SignatureVerifier::summary($sigs), 'unit' => $unit,
            'next' => $steps->firstWhere('status', 'waiting'), 'verifyUrl' => route('signing.verify.code', $doc->code), 'maxKb' => $this->maxKb(),
        ]);
    }

    public function download(int $document, int $version)
    {
        $doc = $this->doc($document);
        $v = DocumentSigning::version($doc, $version);
        abort_unless($v, 404);

        return SecureFiles::respond(DocumentSigning::fullPath($v), $v->file_path, DocumentSigning::downloadName($doc, $version), true, 'application/pdf',
            ['signing_document' => $doc->id, 'version' => $version]);
    }

    public function upload(Request $request, int $document)
    {
        $doc = $this->doc($document);
        $request->validate(['file' => 'required|file|mimes:pdf|mimetypes:application/pdf|max:' . $this->maxKb()]);
        try {
            $sig = DocumentSigning::addSigned($doc, (string) file_get_contents($request->file('file')->getRealPath()), session('admin_user_id'));
        } catch (SigningRefused $e) {
            AdminAudit::record('signing.upload_refused', 'signing_document:' . $doc->id, [], 422);

            return back()->with('error', $e->getMessage());
        }
        AdminAudit::record('signing.signature_added', 'signing_document:' . $doc->id, ['serial' => $sig['serial'], 'state' => $sig['state']]);
        $fresh = DB::table('signing_documents')->find($doc->id);

        return back()->with('success', $fresh->status === 'completed'
            ? 'Signature by ' . $sig['signer'] . ' accepted. Every signatory has signed: the document is complete.'
            : 'Signature by ' . $sig['signer'] . ' accepted. Download the new version for the next signatory.');
    }

    public function cancel(Request $request, int $document)
    {
        $doc = $this->doc($document);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            DocumentSigning::cancel($doc, $data['reason'], session('admin_user_id'));
        } catch (SigningRefused $e) {
            return back()->with('error', $e->getMessage());
        }
        AdminAudit::record('signing.document_cancelled', 'signing_document:' . $doc->id);

        return back()->with('success', 'Document cancelled. Its versions stay on record.');
    }

    // ------------------------------------------------------------------ certificates

    public function certificates()
    {
        $this->ready();
        $list = DB::table('signing_certificates')->orderByDesc('is_active')->orderBy('name')->get();

        return view('admin.signing.certificates', ['list' => $list, 'trustInstalled' => Trust::bundleInstalled(),
            'trust' => array_map(fn ($pem) => Trust::describe($pem), array_values(Trust::bundle()))]);
    }

    public function storeCertificate(Request $request)
    {
        $this->ready();
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'position_title' => 'nullable|string|max:150',
            'serial_number' => 'nullable|string|max:100',
            'certificate' => 'required|file|max:64|extensions:cer,crt,pem,der',
        ]);
        $personnelId = null;
        if (!empty($data['serial_number'])) {
            $p = $this->scope->personnelQuery()->where('serial_number', trim($data['serial_number']))->first();
            if (!$p) {
                return back()->withInput()->with('error', 'No person with that serial number in your scope.');
            }
            $personnelId = $p->id;
        }
        try {
            $id = DocumentSigning::registerCertificate((string) file_get_contents($request->file('certificate')->getRealPath()),
                $data['name'], $data['position_title'] ?? null, $personnelId, session('admin_user_id'));
        } catch (SigningRefused $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        AdminAudit::record('signing.certificate_registered', 'signing_certificate:' . $id);

        return back()->with('success', 'Certificate registered.');
    }

    public function deactivateCertificate(Request $request, int $certificate)
    {
        $this->ready();
        $cert = DB::table('signing_certificates')->find($certificate);
        abort_unless($cert && $cert->is_active, 404);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        DocumentSigning::deactivateCertificate($cert, $data['reason'], session('admin_user_id'));
        AdminAudit::record('signing.certificate_deactivated', 'signing_certificate:' . $cert->id);

        return back()->with('success', 'Certificate deactivated. Signatures already made with it stay valid.');
    }

    // ------------------------------------------------------------------ checking any file

    public function verifyForm()
    {
        return view('admin.signing.verify', ['result' => null, 'maxKb' => $this->maxKb(), 'trustInstalled' => Trust::bundleInstalled()]);
    }

    public function verifyCheck(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:' . $this->maxKb(),
            'signature' => 'nullable|file|max:256|extensions:p7s,p7m,sig',
        ]);
        $bytes = (string) file_get_contents($request->file('file')->getRealPath());
        $result = self::check($bytes, $request->file('signature') ? (string) file_get_contents($request->file('signature')->getRealPath()) : null);
        AdminAudit::record('signing.file_checked', null, ['state' => $result['summary']['state'], 'signatures' => count($result['sigs'])]);

        return view('admin.signing.verify', ['result' => $result, 'maxKb' => $this->maxKb(), 'trustInstalled' => Trust::bundleInstalled()]);
    }

    /** @return array{kind: string, sigs: array, summary: array, sha256: string} */
    private static function check(string $bytes, ?string $p7s): array
    {
        if ($p7s !== null) {
            $sigs = [SignatureVerifier::detached($bytes, $p7s)];
            $kind = 'detached';
        } elseif (str_starts_with($bytes, '%PDF-')) {
            $sigs = SignatureVerifier::pdf($bytes);
            $kind = 'pdf';
        } else {
            $sigs = [];
            $kind = 'other';
        }

        return ['kind' => $kind, 'sigs' => $sigs, 'summary' => SignatureVerifier::summary($sigs), 'sha256' => hash('sha256', $bytes)];
    }

    // ------------------------------------------------------------------ public check

    private function publicDoc(string $code): ?object
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code) || !DocumentSigning::ready()) {
            return null;
        }

        return DB::table('signing_documents')->where('code', $code)->whereIn('status', ['in_progress', 'completed'])->first();
    }

    private function publicSteps(object $doc)
    {
        return DB::table('signing_steps as s')->join('signing_certificates as c', 'c.id', '=', 's.certificate_id')
            ->where('s.document_id', $doc->id)->orderBy('s.position')
            ->get(['s.position', 's.status', 's.signed_at', 's.role_label', 'c.name', 'c.position_title']);
    }

    public function publicShow(Request $request, ?string $code = null)
    {
        $code = strtoupper(trim((string) ($code ?? $request->query('code', ''))));
        $doc = $code !== '' ? $this->publicDoc($code) : null;

        return view('pages.verify-document', ['code' => $code, 'doc' => $doc, 'steps' => $doc ? $this->publicSteps($doc) : collect(),
            'final' => $doc ? DocumentSigning::version($doc) : null, 'check' => null, 'maxKb' => $this->maxKb()]);
    }

    public function publicCheck(Request $request, string $code)
    {
        $doc = $this->publicDoc($code);
        abort_unless($doc, 404);
        $request->validate(['file' => 'required|file|mimes:pdf|mimetypes:application/pdf|max:' . $this->maxKb()]);
        $bytes = (string) file_get_contents($request->file('file')->getRealPath());   // checked, never stored
        $sha = hash('sha256', $bytes);
        $match = DB::table('signing_versions')->where('document_id', $doc->id)->where('sha256', $sha)->value('version_no');
        $result = self::check($bytes, null);

        return view('pages.verify-document', ['code' => $doc->code, 'doc' => $doc, 'steps' => $this->publicSteps($doc),
            'final' => DocumentSigning::version($doc), 'maxKb' => $this->maxKb(),
            'check' => ['match' => $match ? (int) $match : null, 'latest' => (int) $doc->current_version] + $result]);
    }
}
