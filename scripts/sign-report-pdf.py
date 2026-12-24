import sys
from datetime import datetime, timezone
from io import BytesIO
from pathlib import Path

from cryptography.hazmat.primitives import serialization
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.sign import fields, signers


def sign_report(directory: Path) -> None:
    document = BytesIO(sys.stdin.buffer.read())
    chain_file = directory / "chain.pem"
    password_file = directory / "passphrase"
    signer = signers.SimpleSigner.load(
        str(directory / "key.pem"),
        str(directory / "certificate.pem"),
        ca_chain_files=[str(chain_file)] if chain_file.is_file() else (),
        key_passphrase=password_file.read_bytes().rstrip(b"\r\n") if password_file.is_file() else None,
    )
    if signer is None:
        raise ValueError("The report signing identity could not be loaded")
    public_key = serialization.load_der_private_key(signer.signing_key.dump(), None).public_key()
    certificate_key = serialization.load_der_public_key(signer.signing_cert.public_key.dump())
    encoding = serialization.Encoding.DER
    format_ = serialization.PublicFormat.SubjectPublicKeyInfo
    if public_key.public_bytes(encoding, format_) != certificate_key.public_bytes(encoding, format_):
        raise ValueError("The report signing key does not match its certificate")
    validity = signer.signing_cert["tbs_certificate"]["validity"].native
    if not validity["not_before"] <= datetime.now(timezone.utc) <= validity["not_after"]:
        raise ValueError("The report signing certificate is outside its validity period")

    writer = IncrementalPdfFileWriter(document)
    metadata = signers.PdfSignatureMetadata(
        field_name="EduVerseReportSignature",
        reason="Published school report card",
        subfilter=fields.SigSeedSubFilter.PADES,
    )
    signed = signers.sign_pdf(writer, metadata, signer=signer)
    sys.stdout.buffer.write(signed.getbuffer())


if __name__ == "__main__":
    sign_report(Path(sys.argv[1]))
