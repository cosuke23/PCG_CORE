"""
Test fixtures for document signing (tests/Feature/DocumentSigningTest.php, docs/DIGITAL_SIGNATURES.md).

Makes a throwaway test PKI shaped like PNPKI (root CA -> individual CA -> signers), a CRL,
and PDFs signed the way Adobe Acrobat signs them (incremental updates, one per signer),
with pyHanko. Only public certificates, the CRL and signed files are written: the private
keys exist in memory while this runs and are never saved, so the fixtures cannot sign
anything new. Nothing here is a real PNPKI certificate.

    python3 -m venv /tmp/sigenv && /tmp/sigenv/bin/pip install pyhanko cryptography
    /tmp/sigenv/bin/python tests/fixtures/signing/make_fixtures.py
"""
import datetime as dt
import io
import os

from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from cryptography.hazmat.primitives.serialization import pkcs7
from cryptography.x509.oid import NameOID, ExtendedKeyUsageOID
from pyhanko.sign import signers, fields
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko_certvalidator.registry import SimpleCertificateStore
from asn1crypto import x509 as a1x509, keys as a1keys

OUT = os.path.dirname(os.path.abspath(__file__))
UTC = dt.timezone.utc
NOT_BEFORE = dt.datetime(2026, 1, 1, tzinfo=UTC)
NOT_AFTER = dt.datetime(2046, 1, 1, tzinfo=UTC)
CRL_URL = 'http://crl.test-pnpki.invalid/individual.crl'


def key():
    return rsa.generate_private_key(public_exponent=65537, key_size=2048)


def name(cn, org='Test PNPKI (not real)', email=None):
    attrs = [x509.NameAttribute(NameOID.COUNTRY_NAME, 'PH'), x509.NameAttribute(NameOID.ORGANIZATION_NAME, org),
             x509.NameAttribute(NameOID.COMMON_NAME, cn)]
    if email:
        attrs.append(x509.NameAttribute(NameOID.EMAIL_ADDRESS, email))
    return x509.Name(attrs)


def cert(subject, subject_key, issuer, issuer_key, ca=False, serial=None, crl=True):
    b = (x509.CertificateBuilder().subject_name(subject).issuer_name(issuer).public_key(subject_key.public_key())
         .serial_number(serial or x509.random_serial_number()).not_valid_before(NOT_BEFORE).not_valid_after(NOT_AFTER)
         .add_extension(x509.BasicConstraints(ca=ca, path_length=None), critical=True))
    if ca:
        b = b.add_extension(x509.KeyUsage(digital_signature=False, content_commitment=False, key_encipherment=False, data_encipherment=False,
                                          key_agreement=False, key_cert_sign=True, crl_sign=True, encipher_only=False, decipher_only=False), critical=True)
    else:
        b = b.add_extension(x509.KeyUsage(digital_signature=True, content_commitment=True, key_encipherment=False, data_encipherment=False,
                                          key_agreement=False, key_cert_sign=False, crl_sign=False, encipher_only=False, decipher_only=False), critical=True)
        b = b.add_extension(x509.ExtendedKeyUsage([ExtendedKeyUsageOID.EMAIL_PROTECTION]), critical=False)
        if crl:
            b = b.add_extension(x509.CRLDistributionPoints([x509.DistributionPoint([x509.UniformResourceIdentifier(CRL_URL)], None, None, None)]), critical=False)
    return b.sign(issuer_key, hashes.SHA256())


def pem(c):
    return c.public_bytes(serialization.Encoding.PEM)


def write(fn, data):
    with open(os.path.join(OUT, fn), 'wb') as f:
        f.write(data)


def minimal_pdf(title):
    """A one-page PDF with a classic xref table, like a browser's Save as PDF."""
    stream = f'BT /F1 18 Tf 72 720 Td ({title}) Tj ET'.encode()
    objs = [
        b'<< /Type /Catalog /Pages 2 0 R >>',
        b'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        b'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        b'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        b'<< /Length ' + str(len(stream)).encode() + b' >>\nstream\n' + stream + b'\nendstream',
    ]
    out = io.BytesIO()
    out.write(b'%PDF-1.7\n%\xe2\xe3\xcf\xd3\n')
    offsets = []
    for i, o in enumerate(objs, 1):
        offsets.append(out.tell())
        out.write(f'{i} 0 obj\n'.encode() + o + b'\nendobj\n')
    xref = out.tell()
    out.write(f'xref\n0 {len(objs) + 1}\n0000000000 65535 f \n'.encode())
    for off in offsets:
        out.write(f'{off:010d} 00000 n \n'.encode())
    out.write(f'trailer\n<< /Size {len(objs) + 1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n'.encode())
    return out.getvalue()


def a1cert(c):
    return a1x509.Certificate.load(c.public_bytes(serialization.Encoding.DER))


def a1key(k):
    return a1keys.PrivateKeyInfo.load(k.private_bytes(serialization.Encoding.DER, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()))


def sign_pdf(data, signer_cert, signer_key, chain, field):
    s = signers.SimpleSigner(signing_cert=a1cert(signer_cert), signing_key=a1key(signer_key),
                             cert_registry=SimpleCertificateStore.from_certs([a1cert(c) for c in chain]))
    w = IncrementalPdfFileWriter(io.BytesIO(data))
    meta = signers.PdfSignatureMetadata(field_name=field, md_algorithm='sha256')
    out = signers.PdfSigner(meta, signer=s, new_field_spec=fields.SigFieldSpec(sig_field_name=field)).sign_pdf(w)
    return out.getvalue()


root_k, ica_k, a_k, b_k, c_k, other_k, stranger_k = key(), key(), key(), key(), key(), key(), key()
root_n, ica_n = name('Test PNPKI Root CA'), name('Test PNPKI Individual CA')
root = cert(root_n, root_k, root_n, root_k, ca=True)
ica = cert(ica_n, ica_k, root_n, root_k, ca=True)
a = cert(name('JUAN DELA CRUZ', email='juan.delacruz@test.invalid'), a_k, ica_n, ica_k)
b = cert(name('MARIA SANTOS', email='maria.santos@test.invalid'), b_k, ica_n, ica_k)
c = cert(name('CARLOS REVOKED', email='carlos@test.invalid'), c_k, ica_n, ica_k, serial=0x5EED)
other_root = cert(name('Unknown CA', org='Not PNPKI'), other_k, name('Unknown CA', org='Not PNPKI'), other_k, ca=True)
stranger = cert(name('SOMEONE ELSE', org='Not PNPKI'), stranger_k, other_root.subject, other_k, crl=False)

write('trust.pem', pem(root) + pem(ica))
write('root.pem', pem(root))
for fn, cc in [('signer-a.pem', a), ('signer-b.pem', b), ('signer-c.pem', c), ('stranger.pem', stranger)]:
    write(fn, pem(cc))
write('signer-a.cer', a.public_bytes(serialization.Encoding.DER))

crl = (x509.CertificateRevocationListBuilder().issuer_name(ica_n)
       .last_update(dt.datetime(2026, 6, 2, tzinfo=UTC)).next_update(dt.datetime(2045, 12, 1, tzinfo=UTC))
       .add_revoked_certificate(x509.RevokedCertificateBuilder().serial_number(0x5EED).revocation_date(dt.datetime(2026, 6, 1, tzinfo=UTC)).build())
       .sign(ica_k, hashes.SHA256()))
write('individual.crl', crl.public_bytes(serialization.Encoding.DER))

original = minimal_pdf('Special Order No. 123 s. 2026 (test document)')
write('original.pdf', original)
signed_a = sign_pdf(original, a, a_k, [ica, root], 'Signature1')
write('signed-a.pdf', signed_a)
signed_ab = sign_pdf(signed_a, b, b_k, [ica, root], 'Signature2')
write('signed-ab.pdf', signed_ab)
write('signed-c.pdf', sign_pdf(original, c, c_k, [ica, root], 'Signature1'))
write('signed-stranger.pdf', sign_pdf(original, stranger, stranger_k, [other_root], 'Signature1'))

# a byte inside the signed page content changed after signing
pos = signed_a.index(b'(Special Order No. 123') + 20
write('signed-a-tampered.pdf', signed_a[:pos] + (b'9' if signed_a[pos:pos + 1] != b'9' else b'8') + signed_a[pos + 1:])

# an unsigned incremental update appended after the signature (e.g. the text edited later)
tail = original[original.rindex(b'startxref') + 10:].split(b'\n')[0]
prev = signed_a[signed_a.rindex(b'startxref') + 10:].split(b'\n')[0].strip()
edit_off = len(signed_a)
stream = b'BT /F1 18 Tf 72 720 Td (Special Order No. 999 s. 2026 (edited)) Tj ET'
upd = b'5 0 obj\n<< /Length ' + str(len(stream)).encode() + b' >>\nstream\n' + stream + b'\nendstream\nendobj\n'
xref_off = edit_off + len(upd)
upd += f'xref\n5 1\n{edit_off:010d} 00000 n \ntrailer\n<< /Size 6 /Root 1 0 R /Prev {int(prev)} >>\nstartxref\n{xref_off}\n%%EOF\n'.encode()
write('signed-a-edited.pdf', signed_a + upd)

# another format: a detached CMS signature (.p7s) over a text file
sample = b'MEPCOM HRMIS test file signed with a detached signature.\n'
write('sample.txt', sample)
p7s = (pkcs7.PKCS7SignatureBuilder().set_data(sample).add_signer(a, a_k, hashes.SHA256()).add_certificate(ica)
       .sign(serialization.Encoding.DER, [pkcs7.PKCS7Options.DetachedSignature, pkcs7.PKCS7Options.Binary]))
write('sample.txt.p7s', p7s)
print('fixtures written to', OUT)
