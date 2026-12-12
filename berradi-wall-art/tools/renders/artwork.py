"""2D artwork used inside the renders (engraved portraits, printed photo of the light box), drawn with Pillow."""
import math
import os
import tempfile

from PIL import Image, ImageChops, ImageDraw, ImageFilter, ImageFont

HERE = os.path.dirname(os.path.abspath(__file__))
SCRIPT = os.path.join(HERE, 'fonts', 'script.ttf')
SANS = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'
TMP = os.path.join(tempfile.gettempdir(), 'bwa-render-art')
os.makedirs(TMP, exist_ok=True)


def _couple_mask(size, cx, cy, r):
    """Two people side by side (silhouettes), returned as an L mask."""
    m = Image.new('L', size, 0)
    d = ImageDraw.Draw(m)
    # her: long hair behind the head, slightly lower and tilted towards him
    hx, hy = cx - r * 0.62, cy + r * 0.08
    d.ellipse([hx - r * 0.62, hy - r * 0.62, hx + r * 0.62, hy + r * 1.25], fill=255)          # hair
    d.ellipse([hx - r * 0.42, hy - r * 0.52, hx + r * 0.42, hy + r * 0.52], fill=255)          # face
    d.pieslice([hx - r * 1.0, hy + r * 0.75, hx + r * 1.0, hy + r * 2.6], 180, 360, fill=255)  # shoulders
    # him
    gx, gy = cx + r * 0.58, cy - r * 0.12
    d.ellipse([gx - r * 0.44, gy - r * 0.56, gx + r * 0.44, gy + r * 0.54], fill=255)
    d.rectangle([gx - r * 0.18, gy + r * 0.4, gx + r * 0.18, gy + r * 0.85], fill=255)        # neck
    d.pieslice([gx - r * 1.1, gy + r * 0.8, gx + r * 1.1, gy + r * 2.8], 180, 360, fill=255)
    return m


def _features(d, cx, cy, r, color, w):
    """Light facial strokes so the silhouettes read as a portrait."""
    hx, hy = cx - r * 0.62, cy + r * 0.08
    gx, gy = cx + r * 0.58, cy - r * 0.12
    for x, y in ((hx, hy), (gx, gy)):
        d.arc([x - r * 0.22, y - r * 0.05, x - r * 0.06, y + r * 0.06], 200, 340, fill=color, width=w)
        d.arc([x + r * 0.06, y - r * 0.05, x + r * 0.22, y + r * 0.06], 200, 340, fill=color, width=w)
        d.arc([x - r * 0.15, y + r * 0.18, x + r * 0.15, y + r * 0.34], 20, 160, fill=color, width=w)
    # hair strands
    for i in range(7):
        a = math.radians(200 + i * 18)
        d.arc([hx - r * 0.6 + i * 2, hy - r * 0.6, hx + r * 0.6 - i * 2, hy + r * 1.2], math.degrees(a) - 8, math.degrees(a) + 30, fill=color, width=w)
    d.arc([gx - r * 0.46, gy - r * 0.6, gx + r * 0.46, gy + r * 0.2], 190, 350, fill=color, width=w * 2)


def _hatch(mask, spacing, width, angle=35):
    """Line hatching inside a mask (laser engraving look)."""
    W, H = mask.size
    big = Image.new('L', (W * 2, H * 2), 0)
    d = ImageDraw.Draw(big)
    for y in range(0, H * 2, spacing):
        d.line([(0, y), (W * 2, y)], fill=255, width=width)
    big = big.rotate(angle, resample=Image.BICUBIC).crop((W // 2, H // 2, W // 2 + W, H // 2 + H))
    return ImageChops.multiply(big, mask)


def _centered(d, text, font, cx, y, fill):
    b = d.textbbox((0, 0), text, font=font)
    d.text((cx - (b[2] - b[0]) / 2, y), text, font=font, fill=fill)


def _heart_pts(W, H, inset=0.03, n=240):
    """Heart outline filling the image like the acrylic heart (its bounding box = the image)."""
    raw = []
    for i in range(n):
        t = 2 * math.pi * i / n
        raw.append((16 * math.sin(t) ** 3, 13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)))
    x0, x1 = min(p[0] for p in raw), max(p[0] for p in raw)
    y0, y1 = min(p[1] for p in raw), max(p[1] for p in raw)
    k = 1 - 2 * inset
    return [(W * (inset + (x - x0) / (x1 - x0) * k), H * (inset + (y1 - y) / (y1 - y0) * k)) for x, y in raw]


def engraving(name, names, date, shape='arch', size=1024):
    """White engraving on black (the white parts glow in the acrylic)."""
    img = Image.new('L', (size, int(size * (1.33 if shape == 'arch' else 1.0))), 0)
    W, H = img.size
    cx, cy, r = W / 2, H * (0.40 if shape == 'arch' else 0.40), W * (0.15 if shape == 'arch' else 0.12)
    mask = _couple_mask(img.size, cx, cy, r)
    edge = mask.filter(ImageFilter.FIND_EDGES).filter(ImageFilter.MaxFilter(5))
    if shape == 'heart':
        # keep the portrait inside the heart
        hm = Image.new('L', img.size, 0)
        pts = _heart_pts(W, H, 0.03)
        ImageDraw.Draw(hm).polygon(pts, fill=255)
        hm = hm.filter(ImageFilter.MinFilter(41))
        mask = ImageChops.multiply(mask, hm)
        edge = ImageChops.multiply(edge, hm)
    img = ImageChops.lighter(img, _hatch(mask, 9, 3))
    img = ImageChops.lighter(img, edge)
    d = ImageDraw.Draw(img)
    # engraved border along the edge of the plate
    if shape == 'arch':
        m = int(W * 0.035)
        top = H * 0.28
        d.line([(m, H - m), (m, top)], fill=255, width=5)
        d.line([(W - m, H - m), (W - m, top)], fill=255, width=5)
        d.arc([m, m, W - m, top * 2 - m], 180, 360, fill=255, width=5)
        d.line([(m, H - m), (W - m, H - m)], fill=255, width=5)
    else:
        pts = _heart_pts(W, H, 0.035)
        d.line(pts + [pts[0]], fill=255, width=6)
    # small heart above
    hx, hy, hs = cx, cy - r * 1.05, r * 0.16
    pts = []
    for i in range(60):
        t = 2 * math.pi * i / 60
        pts.append((hx + 16 * math.sin(t) ** 3 * hs / 16, hy - (13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)) * hs / 16))
    d.polygon(pts, fill=255)
    if names:
        _centered(d, names, ImageFont.truetype(SCRIPT, int(W * (0.095 if shape == 'arch' else 0.07))), cx, H * (0.69 if shape == 'arch' else 0.585), 255)
    if date:
        _centered(d, date, ImageFont.truetype(SANS, int(W * 0.04)), cx, H * 0.80, 230)
    img = img.filter(ImageFilter.GaussianBlur(1.2))
    path = os.path.join(TMP, name + '.png')
    Image.merge('RGB', (img, img, img)).save(path)
    return path


def moon_photo(name, label, size=1024):
    """Multiply map for the moon shell: white, with the portrait and the text slightly darker."""
    img = Image.new('L', (size, size), 255)
    mask = _couple_mask(img.size, size / 2, size * 0.42, size * 0.085)
    dark = Image.new('L', img.size, 150)
    img = Image.composite(dark, img, mask.filter(ImageFilter.GaussianBlur(3)))
    d = ImageDraw.Draw(img)
    _centered(d, label, ImageFont.truetype(SCRIPT, int(size * 0.06)), size / 2, size * 0.62, 140)
    img = img.filter(ImageFilter.GaussianBlur(2.5))
    path = os.path.join(TMP, name + '.png')
    Image.merge('RGB', (img, img, img)).save(path)
    return path


def lightbox_print(name, title, line, w=860, h=1140):
    """A printed photo for the light box: sunset over the sea, two people, white caption band."""
    img = Image.new('RGB', (w, h))
    d = ImageDraw.Draw(img)
    sky_h = int(h * 0.62)
    for y in range(sky_h):
        t = y / sky_h
        c = (int(250 - 40 * t), int(170 + 40 * (1 - t) * 0.5 + 30 * t), int(120 + 60 * (1 - t)))
        c = (int(70 + 185 * t ** 0.6), int(90 + 110 * t), int(150 - 40 * t))
        d.line([(0, y), (w, y)], fill=c)
    d.ellipse([w * 0.38, sky_h * 0.62, w * 0.62, sky_h * 0.62 + w * 0.24], fill=(255, 226, 170))
    for y in range(sky_h, int(h * 0.80)):
        t = (y - sky_h) / (h * 0.18)
        d.line([(0, y), (w, y)], fill=(int(220 - 120 * t), int(150 - 70 * t), int(110 - 30 * t)))
    for i in range(18):
        y = sky_h + 10 + i * 9
        d.line([(w * 0.42 - i * 6, y), (w * 0.58 + i * 6, y)], fill=(255, 220, 170), width=2)
    sil = _couple_mask((w, h), w / 2, sky_h * 0.86, w * 0.055)
    img.paste((40, 28, 30), (0, 0), sil)
    d.rectangle([0, int(h * 0.80), w, h], fill=(250, 248, 243))
    _centered(d, title, ImageFont.truetype(SCRIPT, int(w * 0.085)), w / 2, h * 0.825, (50, 38, 30))
    _centered(d, line, ImageFont.truetype(SANS, int(w * 0.032)), w / 2, h * 0.925, (110, 95, 80))
    img = img.filter(ImageFilter.GaussianBlur(0.6))
    path = os.path.join(TMP, name + '.png')
    img.save(path)
    return path


def crystal_points(name, label, size=1024):
    """Point-cloud engraving for the crystal: white dots on black."""
    import random
    random.seed(7)
    img = Image.new('L', (size, size), 0)
    mask = _couple_mask(img.size, size / 2, size * 0.40, size * 0.13)
    edge = mask.filter(ImageFilter.FIND_EDGES).filter(ImageFilter.MaxFilter(3))
    d = ImageDraw.Draw(img)
    mp = mask.load()
    ep = edge.load()
    for _ in range(26000):
        x, y = random.randrange(size), random.randrange(size)
        if ep[x, y] > 0 or (mp[x, y] > 0 and random.random() < 0.35):
            v = 255 if ep[x, y] > 0 else random.randint(120, 230)
            d.ellipse([x - 1.6, y - 1.6, x + 1.6, y + 1.6], fill=v)
    font = ImageFont.truetype(SCRIPT, int(size * 0.08))
    tl = Image.new('L', img.size, 0)
    _centered(ImageDraw.Draw(tl), label, font, size / 2, size * 0.80, 255)
    tp = tl.load()
    for _ in range(60000):
        x, y = random.randrange(size), random.randrange(int(size * 0.76), size)
        if tp[x, y] > 0:
            d.point((x, y), fill=255)
    img = img.filter(ImageFilter.GaussianBlur(0.8))
    path = os.path.join(TMP, name + '.png')
    Image.merge('RGB', (img, img, img)).save(path)
    return path
