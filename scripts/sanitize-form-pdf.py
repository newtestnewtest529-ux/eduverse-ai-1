import sys
import resource
resource.setrlimit(resource.RLIMIT_AS, (512 * 1024 * 1024, 512 * 1024 * 1024))
import pypdfium2
from reportlab.pdfgen.canvas import Canvas
from reportlab.lib.utils import ImageReader

with pypdfium2.PdfDocument(sys.argv[1]) as source:
    if pypdfium2.raw.FPDF_GetSecurityHandlerRevision(source.raw) >= 0 or not 1 <= len(source) <= 10:
        raise ValueError('Use an unencrypted PDF of at most ten pages.')
    clean = Canvas(sys.argv[2], pageCompression=1)
    for index in range(len(source)):
        page = source[index]
        try:
            width, height = page.get_size()
            if width <= 0 or height <= 0 or width * height * (96 / 72) ** 2 > 4_000_000:
                raise ValueError('PDF page is too large to process.')
            bitmap = page.render(scale=96 / 72)
            try:
                image = bitmap.to_pil()
                clean.setPageSize((width, height))
                clean.drawImage(ImageReader(image), 0, 0, width, height)
                clean.showPage()
                image.close()
            finally:
                bitmap.close()
        finally:
            page.close()
    clean.save()
