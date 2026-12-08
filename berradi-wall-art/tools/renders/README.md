# Product renders (development only)

Photorealistic pictures of the v3.4 linen & LED pack, rendered with Blender (Cycles) from scenes built in Python.
The shop never runs this: the results ship in `resources/template-media/images/{template}-{n}.jpg`.

```bash
pip install bpy==5.0.1 pillow          # Python 3.11
RENDER_SIZE=1000 RENDER_SAMPLES=80 python tools/renders/products.py /tmp/renders [shot ...]
# then convert each PNG to JPEG (quality 86) into resources/template-media/images
php bin/console templates:videos      # remake the clips from the renders (needs ffmpeg)
```

- `scenes.py`: materials (terry / waffle / satin fabric, wood, glass, engraved acrylic), lights, camera, helpers.
- `products.py`: one function per product and the `SHOTS` list (`{template}-{n}` = picture n of the template).
- `artwork.py`: the 2D artwork engraved or printed on the lamps (drawn with Pillow).
- `fonts/script.ttf`: Dancing Script, SIL Open Font License (`fonts/OFL-DancingScript.txt`).

Everything is original: no photo or picture from another shop or photo bank.
