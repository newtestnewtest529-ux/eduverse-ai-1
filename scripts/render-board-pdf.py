import sys
import resource
resource.setrlimit(resource.RLIMIT_AS, (512 * 1024 * 1024, 512 * 1024 * 1024))
resource.setrlimit(resource.RLIMIT_CPU, (10, 10))
import pypdfium2
from PIL import Image
with pypdfium2.PdfDocument(sys.argv[1]) as doc:
    index = int(sys.argv[3]) - 1
    if index < 0 or index >= len(doc) or len(doc) > 10:
        raise ValueError('Invalid PDF page')
    page = doc[index]
    w, h = page.get_size()
    if w <= 0 or h <= 0:
        raise ValueError('Invalid page size')
    bitmap = page.render(scale=min(1600/w, 900/h, 2))
    image = bitmap.to_pil().convert('RGB')
    image.thumbnail((1600, 900))
    canvas = Image.new('RGB', (1600, 900), 'white')
    canvas.paste(image, ((1600-image.width)//2, (900-image.height)//2))
    canvas.save(sys.argv[2], 'PNG')
    image.close()
    bitmap.close()
    page.close()
