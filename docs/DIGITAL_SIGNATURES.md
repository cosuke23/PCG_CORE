# Digital signatures: PNPKI signing in the HRMIS

TOR V5 1.12 asks for:
- PNPKI certificates (issued by DICT);
- signing and verification based on certificates;
- signing of PDF and other formats;
- several signatories on one document;
- checks of the signer's identity, the certificate's validity and the document's integrity.

This page describes how the HRMIS does that (owner request 2026-12-08). It then compares it with DICT's own signing apps and with blockchain "signatures".

Research items are marked **(to confirm)** where they come from search summaries rather than from the primary text. Check them with DICT (info.pnpki@dict.gov.ph) and the issuing agencies before anyone relies on them.

## How it works

**The HRMIS never signs and never holds anyone's private key.** Each signatory signs on their own computer with their own PNPKI certificate, the way PNPKI is meant to be used:
- a `.p12` file, or a USB token issued by DICT;
- in Adobe Acrobat Reader, Foxit or DICT's PhilSign app.

The HRMIS:
- keeps the document and every version of it;
- checks every signature;
- refuses any file that is not exactly the previous version with one valid signature added.

```
HR uploads final PDF ──► v1 (original)
        │ download v1 → signatory 1 signs in Acrobat/PhilSign (incremental update)
        ▼
HR uploads signed file ─► server checks ─► v2 (+ signature 1)
        │ download v2 → signatory 2 signs
        ▼
HR uploads signed file ─► server checks ─► v3 (+ signature 2) … completed
```

For each upload, the server accepts the file only when all of these hold (`App\Support\Signing\DocumentSigning::addSigned`):

1. The file **starts with the exact bytes of the current version**. Nothing that was already signed may change: no "Save as", no page edits, no re-printing to PDF.
2. It adds **exactly one** new signature, and that signature **covers the whole new file** (its byte range runs to the end).
3. The signature is **cryptographically valid** for the bytes it covers. OpenSSL checks it as a CMS detached signature: `adbe.pkcs7.detached` / `ETSI.CAdES.detached`.
4. It was made with **the certificate registered for that step's signatory**. The match is on the SHA-256 fingerprint, so a valid signature by the wrong person is refused.
5. The certificate **leads to the PNPKI root and intermediate certificates** installed on the server (`PCG_PNPKI_CA_BUNDLE`).
6. Every certificate in the chain **was valid at the signing time**.
7. The certificate is **not on DICT's revocation list**. The list is fetched from the address named in the certificate, cached for a day, and believed only when its signature checks out against the issuing CA.

If the list cannot be reached, the result says "revocation not checked" and the signature is still accepted. That is a known limit (below).

### Where things are

| What | Where |
|---|---|
| Signed documents, workflow | `/admin/signing` (`signing.view`: super_admin, hr_admin, records_approver, auditor; `signing.manage`: super_admin, hr_admin). Documents belong to a unit and follow OrgScope. |
| Signatories' certificates | `/admin/signing/certificates` (`signing.certificates`: super_admin). Accepts only a **public** certificate (.cer/.crt/.pem). It refuses private keys and .p12 files, CA certificates, expired certificates and, while `PCG_SIGNING_REQUIRE_TRUSTED` is on, certificates that do not lead to PNPKI. Deactivated with a reason, never deleted. |
| Check any signed file | `/admin/signing/verify`: PDFs, or any other file together with its detached `.p7s` signature ("other formats"). The file is checked and discarded. |
| Public check | `/verify/document/{code}`: the document title, its signatories and their signing times. "Check your copy" uploads a PDF and compares it with every stored version, then reads its signatures. The upload is throttled to 5 a minute per address and never stored. |
| Code | `app/Support/Signing/` (`SignatureVerifier`, `Trust`, `Der`, `DocumentSigning`), `DocumentSigningController`, views `admin/signing/*`, `pages/verify-document` |
| Data | Migration `2026_12_08_000002` creates `signing_documents`, `signing_steps`, `signing_versions` and `signing_certificates`. Files are AES-256-GCM encrypted in the `signed-documents` upload area (`PCG_SIGNING_ROOT`). |
| Audit | `signing.document_created`, `signing.signature_added`, `signing.upload_refused`, `signing.document_cancelled`, `signing.certificate_registered`, `signing.certificate_deactivated`, `signing.file_checked`, and `file.download` for each version downloaded. |
| Tests | `tests/Feature/DocumentSigningTest.php` uses a throwaway test PKI shaped like PNPKI (`tests/fixtures/signing`, made by `make_fixtures.py` with pyHanko; no private keys kept). It covers valid, multi-signer, tampered, edited-after-signing, unknown CA, revoked, detached .p7s, wrong signer, scope and public check. |

### Settings (`.env`)

| Variable | Default | Meaning |
|---|---|---|
| `PCG_PNPKI_CA_BUNDLE` | `storage/app/private/pnpki/trust.pem` | DICT's PNPKI root and intermediate certificates (PEM). **Without it no signer can be confirmed.** |
| `PCG_SIGNING_REQUIRE_TRUSTED` | true | A step accepts only signatures whose certificate leads to the bundle. |
| `PCG_SIGNING_CHECK_REVOCATION` | true | Fetch the revocation list (CRL) named in each certificate. Needs outbound HTTP from the server to DICT. |
| `PCG_SIGNING_CRL_TIMEOUT` | 5 | Seconds to wait for a revocation list. |
| `PCG_SIGNING_MAX_KB` | 20480 | Largest PDF accepted. |
| `PCG_SIGNING_ROOT` | `storage/app/private/signed-documents` | Where the encrypted versions are kept (inside the PHP pool's `open_basedir`). |

### Before first use (server owner)

1. **Get the PNPKI certificates from DICT.** Download the Root CA and the intermediate (GovCA / Individual) certificates from the PNPKI repository or from DICT. **Confirm their SHA-256 fingerprints with DICT by a second channel** (letter or phone, not the same website). Save them in one PEM file at `PCG_PNPKI_CA_BUNDLE`. Until then, every page says no PNPKI root is installed.
2. **Revocation.** Check that the server can reach the CRL address printed in a real PNPKI certificate (it shows on Signatory certificates after one is registered). If Hermes may not reach it, set `PCG_SIGNING_CHECK_REVOCATION=false` and accept that limit in writing.
3. **Register the signatories.** Each signatory exports their public certificate (.cer) from Acrobat (Preferences › Signatures › Identities & Trusted Certificates › Export), PhilSign or the Windows certificate store. A super admin registers it.
4. **Tell signatories the one rule:** sign the exact file downloaded from the HRMIS and change nothing else. If Acrobat is set to add long-term validation data after signing, it appends a second update; the HRMIS then refuses the file with "Something was added to the file after the new signature". Sign without that option, or tell the system administrator.

### Known limits

- **Signing time.** Without a timestamp from a time-stamping authority, the signing time is the signer's own computer clock. DICT runs one (`http://govca.npki.gov.ph:8442/signserver/tsa?workerName=TimeStampSigner`, **to confirm**), and signatories can set it in Acrobat or PhilSign. The HRMIS shows whether a timestamp is present but does not verify the timestamp separately yet.
- **Revocation** uses the CRL only (no OCSP). An unreachable list gives "revocation not checked", not a refusal.
- **No agency seal yet.** The HRMIS does not stamp documents with an agency (organization) certificate. That needs DICT's agency certificate profile and a decision on where the key lives (HSM or token). It is left until DICT confirms both.
- **Appointment papers.** CSC Resolution No. 2301126 (Dec 2023) allows digital signatures but excludes the HRMPSB chair's signature on copies of appointments (**to confirm** the exact wording). Keep those wet-signed until CSC says otherwise.

## Comparison: the HRMIS with PNPKI, DICT's apps, and blockchain

### What each one is

| | **HRMIS + PNPKI (this module)** | **DICT signing apps (PhilSign, eGovDocs)** | **Blockchain "signature" (hash anchoring)** |
|---|---|---|---|
| What it proves | **Who signed** (identity bound by DICT to a person), **that the file is unchanged**, and the order of signatories | Who signed and that the file is unchanged (the same PNPKI signature; the apps are only the tool used to make it) | **That this exact file existed by a certain time and has not changed since.** Not who signed: a hash on a chain names nobody. |
| Legal footing | RA 8792 (E-Commerce Act) secs. 8–9 on electronic signatures; EO 810 s.2009 (PNPKI); ARTA MC 2020-06; CSC Res. 2301126 (agencies use DICT PNPKI for officials and employees); DBM CL 2024-7 (digital signatures on NOSI/NOSA); RA 12254 E-Governance Act (2025, IRR 24 Mar 2026) (**to confirm** each) | Same as PNPKI: the signature is a PNPKI signature | No law found that recognizes a blockchain hash as an electronic signature. Agencies using it pair it with PNPKI (SEC VERITAS) or treat it as an extra integrity record (DBM pilot) (**to confirm**) |
| Who holds the key | Each signatory: a `.p12` file (downloadable once) or a USB token. The HRMIS never sees it. | Each signatory, inside the app or on a token | Whoever runs the anchoring service holds the wallet that writes to the chain |
| Several signatories | Yes, in order, each checked against the registered person | Each signs in turn in the app; no shared workflow, register or check against a list of expected signatories | Not applicable (no signer). Each version's hash could be anchored. |
| Verifying | `/admin/signing/verify`, the public `/verify/document/{code}`, or Acrobat once the PNPKI root is trusted | Acrobat / Foxit / the app | A website or explorer that recomputes the hash and finds it on the chain |
| Cost | Free certificates (DICT), up to 2 years, no renewal (apply again) (**to confirm**); no running cost beyond the HRMIS | Free (PhilSign is free on Google Play, DICT Cybersecurity Bureau, v3.3.0, Mar 2025) (**to confirm**) | Transaction fees on public chains (e.g. Polygon) or a vendor contract; outages and fee changes outside PCG's control |
| Personal data | Certificates carry the signer's name and email. Files stay on PCG's server, encrypted. | Files pass through the signer's device and app | A hash written to a public chain is **permanent**. A hash of a small or guessable personal-data file can be matched, so it must be salted. It cannot be erased if the Data Privacy Act requires it. |
| PCG control | Full: runs on Hermes, inside the tailnet, audited | The app is DICT's. **No signing API found** to connect an app to the HRMIS. | Depends on a chain and often a vendor (lock-in) |
| Status in government | PNPKI is the government standard; CSC directs agencies to it | PhilSign is live. eGovDocs in the eGovPH app was announced in Jan 2026 for a Mar 2026 launch; **launch not confirmed**. | Pilots: DBM SARO/NCA hashes on Polygon with BayaniChain/ExakIT (blockchain.dbm.gov.ph, Jul 30 2025); DPWH "Digital Bayanihan Chain" (Sep 2025); SEC MC 23 s.2026 "VERITAS" (PNPKI seal + QR, hash optionally on a blockchain); HB 658 is still a bill (**to confirm** each) |

### How they fit together

- **PhilSign and Acrobat are how a signatory signs; the HRMIS is where the signed file is checked, kept and tracked.** They work together without any integration: a signatory may use PhilSign, Acrobat or Foxit, and the HRMIS accepts the result because it is a standard PNPKI PDF signature. What DICT's apps do not give PCG:
  - a register of who must sign, in what order;
  - a refusal when the wrong person signs or the text changed between signatures;
  - one encrypted, audited copy of every version;
  - a public check page with a code.
- **Blockchain adds nothing about identity, which is what the TOR asks for.** Its one extra is an outside timestamp that PCG does not control. The HRMIS already gives the same tamper-evidence through:
  - the SHA-256 of each version and the signatures themselves;
  - audit rows that cannot be changed from the application.
  
  A trusted timestamp from DICT's time-stamping service (above) gives a signing time vouched for by a third party, without fees, permanence or vendor lock-in.

### Recommendation

1. **Use PNPKI as built here** for HR documents that need signatures: special orders, certificates, endorsements, NOSI/NOSA where DBM rules allow.
2. **Ask signatories to add DICT's timestamp** when they sign (Acrobat or PhilSign setting), and add timestamp verification to the HRMIS later.
3. **Do not adopt blockchain anchoring now.** Revisit it only if a PCG or national directive requires it (as SEC VERITAS does for SEC). If it is ever added, it should be an extra step after the PNPKI signatures: anchor a **salted** hash of the final version only, never personal data.
4. **Questions for DICT** (info.pnpki@dict.gov.ph):
   - the agency certificate profile for an organization seal;
   - the CRL and OCSP addresses for individual certificates, and whether Hermes may reach them;
   - the fingerprints of the current Root CA and GovCA;
   - whether PhilSign or eGovDocs will offer an API for agency systems.
