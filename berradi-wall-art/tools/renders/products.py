"""Product scenes for the v3.4 templates. Run: bl/bin/python tools/renders/products.py OUT_DIR [shot ...]"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bpy  # noqa: E402
from scenes import (FONT_SCRIPT, area_light, backdrop, box, camera, cylinder, emission, engraved_acrylic, fabric,  # noqa: E402
                    floor, glass, heart_points, hexrgb, image_emission, plain, plate_from_points, point_light, render,
                    reset, text, thread, wood, world_color)
import artwork  # noqa: E402

R = math.radians
GOLD = 'C9A14A'


# ---------------------------------------------------------------------------------------------------------- shared sets

def studio_set(surface='D9CFC1', wall='E6DFD4', key=55, fill=8, warm='FFF0DC'):
    world_color('F4F1EC', 0.08)
    floor(fabric('Linen', surface, 'waffle'))
    backdrop(plain('Wall', wall, 0.9), y=1.6)
    # window light from the left, low: shows the loops of the terry
    area_light((-1.3, 0.25, 0.55), (0, 0, 0.03), key, 0.9, warm)
    area_light((1.0, -0.6, 1.0), (0, 0, 0), fill, 1.4, 'F2F5FF')
    area_light((0.0, 0.2, 1.6), (0, 0, 0), fill * 0.8, 1.5)


def night_set(table='3A2A1E', wall='15161B'):
    world_color('050507', 0.05)
    floor(wood('Table', '5A3E28', table, 3.0))
    backdrop(plain('Wall', wall, 0.95), y=0.9)
    area_light((-0.8, -0.8, 0.9), (0, 0, 0.1), 6, 1.0, 'AFC4FF')


def folded_robe(x, y, rot, color, name, thread_color, kind='terry', scale=1.0, hood=False, ears=False, sub=''):
    """A bathrobe folded for presentation: body, shawl collar, belt and knot, embroidered name on the chest."""
    s = scale
    cloth = fabric('Robe' + name, color, kind)
    dark = fabric('RobeIn' + name, '%02X%02X%02X' % tuple(int(int(color[i:i + 2], 16) * 0.82) for i in (0, 2, 4)), kind)
    parts = []
    w, h, t = 0.30 * s, 0.38 * s, 0.05 * s
    body = box('Body', (w, h, t), (0, 0, t / 2), cloth, bevel=0.03 * s, segments=8, subsurf=3)
    tex = bpy.data.textures.new('Wrinkle' + name, 'CLOUDS')
    tex.noise_scale = 0.06
    d = body.modifiers.new('Disp', 'DISPLACE')
    d.texture = tex
    d.strength = 0.006 * s
    parts.append(body)
    top = t
    if hood or ears:
        bpy.ops.mesh.primitive_uv_sphere_add(segments=64, ring_count=32, location=(0, h * 0.47, top * 0.75))
        hd = bpy.context.active_object
        hd.scale = (0.15 * s, 0.085 * s, 0.032 * s)
        bpy.ops.object.transform_apply(scale=True)
        bpy.ops.object.shade_smooth()
        hd.data.materials.append(cloth)
        parts.append(hd)
        if ears:
            for sx in (-1, 1):
                bpy.ops.mesh.primitive_uv_sphere_add(segments=48, ring_count=24, location=(sx * 0.085 * s, h * 0.56, top * 0.9))
                e = bpy.context.active_object
                e.scale = (0.04 * s, 0.03 * s, 0.022 * s)
                bpy.ops.object.transform_apply(scale=True)
                bpy.ops.object.shade_smooth()
                e.data.materials.append(cloth)
                parts.append(e)
    # inside of the neck
    parts.append(box('Neck', (0.10 * s, 0.07 * s, 0.003 * s), (0, h * 0.42, top + 0.0004), dark, bevel=0.0015 * s))
    # shawl collar: two rolled bands from the shoulders to the belt, left one over the right one
    for sx, z in ((1, 0.007), (-1, 0.011)):
        bpy.ops.mesh.primitive_cylinder_add(vertices=48, radius=0.03 * s, depth=0.235 * s,
                                            location=(sx * 0.035 * s, h * 0.20, top + z * s - 0.002 * s), rotation=(R(90), 0, R(-sx * 16)))
        band = bpy.context.active_object
        band.scale = (1.0, 0.32, 1.0)
        bv = band.modifiers.new('B', 'BEVEL')
        bv.width = 0.012 * s
        bv.segments = 6
        sm = band.modifiers.new('S', 'SUBSURF')
        sm.levels = 2
        sm.render_levels = 2
        dm = band.modifiers.new('D', 'DISPLACE')
        dm.texture = tex
        dm.strength = 0.003 * s
        bpy.ops.object.shade_smooth()
        band.data.materials.append(cloth)
        parts.append(band)
    # belt wrapped around the folded robe, small knot
    belt = box('Belt', (w + 0.01 * s, 0.045 * s, 0.012 * s), (0, -h * 0.05, top - 0.001 * s), cloth, bevel=0.0055 * s, segments=5, subsurf=2)
    parts.append(belt)
    parts.append(box('Knot', (0.05 * s, 0.055 * s, 0.022 * s), (-0.07 * s, -h * 0.05, top + 0.004 * s), cloth, bevel=0.010 * s, segments=5, subsurf=2, rot=(0, 0, R(8))))
    # embroidery (robe's left chest, viewer's right)
    if name:
        parts.append(text(name, 0.026 * s, (0.105 * s, h * 0.13, top + 0.0009), (0, 0, R(0)), thread('Thread' + name, thread_color)))
        if sub:
            parts.append(text(sub, 0.014 * s, (0.105 * s, h * 0.13 - 0.02 * s, top + 0.0009), (0, 0, 0), thread('ThreadS' + name, thread_color),
                              font='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', extrude=0.0003, bevel=0.0001))
    # group transform
    for p in parts:
        p.location.rotate(__import__('mathutils').Euler((0, 0, rot)))
        p.location.x += x
        p.location.y += y
        p.rotation_euler.z += rot
    return parts


def eucalyptus(x, y, rot, seed=3):
    import random
    rnd = random.Random(seed)
    stem = plain('Stem', '6B5A44', 0.6)
    leaves = [plain('Leaf%d' % i, c, 0.6) for i, c in enumerate(('7F9C8A', '8DA897', '6F8C7B'))]
    ca, sa = math.cos(rot), math.sin(rot)
    def at(t, off=0.0):
        bend = 0.012 * math.sin(t / 0.13 * math.pi / 2)
        return (x + ca * t - sa * (off + bend), y + sa * t + ca * (off + bend))
    for i in range(14):
        t0, t1 = -0.13 + i * 0.0186, -0.13 + (i + 1) * 0.0186
        (x0, y0), (x1, y1) = at(t0), at(t1)
        cylinder('Stem', 0.0022, math.hypot(x1 - x0, y1 - y0) + 0.002, ((x0 + x1) / 2, (y0 + y1) / 2, 0.003), stem,
                 rot=(R(90), 0, math.atan2(y1 - y0, x1 - x0) - R(90)), verts=12)
    for i in range(11):
        t = -0.12 + i * 0.023
        side = 1 if i % 2 else -1
        r = (0.019 - abs(t) * 0.035) * rnd.uniform(0.85, 1.1)
        lx, ly = at(t, side * r * 0.85)
        bpy.ops.mesh.primitive_cylinder_add(vertices=40, radius=r, depth=0.0012, location=(lx, ly, 0.006 + rnd.uniform(0, 0.004)),
                                            rotation=(R(rnd.uniform(-14, 14)), R(rnd.uniform(-14, 14)), rot + rnd.uniform(-0.6, 0.6)))
        o = bpy.context.active_object
        o.scale = (1, 1.25, 1)
        bv = o.modifiers.new('B', 'BEVEL')
        bv.width = 0.0005
        o.data.materials.append(leaves[rnd.randrange(3)])
        bpy.ops.object.shade_smooth()


# ---------------------------------------------------------------------------------------------------------- bath

def robe_couple(variant=1):
    reset()
    studio_set()
    if variant == 2:
        folded_robe(-0.17, 0.0, R(4), 'F4F1EC', 'Adam', '233257', 'waffle')
        folded_robe(0.17, 0.0, R(-4), 'C9CBD0', 'Inès', '233257', 'waffle')
    else:
        folded_robe(-0.17, 0.0, R(4), 'F6F3EE', 'Omar', GOLD, sub='12.06.2026')
        folded_robe(0.17, 0.0, R(-4), 'F6F3EE', 'Salma', GOLD, sub='12.06.2026')
    eucalyptus(0.0, -0.30, R(8))
    camera((0, -0.62, 0.78), (0, -0.01, 0.02), 50)


def robe_single(color, name, thread_color, kind='terry', hood=False, ears=False, scale=1.0, closeup=False, surface='EEE8DF'):
    reset()
    studio_set(surface=surface)
    folded_robe(0, 0, R(-6), color, name, thread_color, kind, scale, hood, ears)
    eucalyptus(-0.24, -0.16, R(60))
    if closeup:
        cam = camera((0.07 * scale, -0.10 * scale, 0.30 * scale), (0.07 * scale, 0.03 * scale, 0.04), 60)
        cam.data.dof.aperture_fstop = 2.8
    else:
        camera((0, -0.40 * scale, 0.52 * scale), (0, 0.01, 0.02), 50)


def towels(color='F6F3EE', color2='DCCBB0', name='Lina', thread_color=GOLD):
    reset()
    studio_set(surface='E7ECE8', wall='EEF2EF')
    c1, c2 = fabric('T1', color), fabric('T2', color2)
    band = fabric('Band', '%02X%02X%02X' % tuple(int(int(color[i:i + 2], 16) * 0.9) for i in (0, 2, 4)), 'waffle')
    z = 0
    for i, (w, d, hgt, m) in enumerate([(0.42, 0.30, 0.07, c1), (0.38, 0.27, 0.06, c2), (0.32, 0.22, 0.055, c1)]):
        b = box('Towel', (w, d, hgt), (0, 0, z + hgt / 2), m, bevel=0.022, segments=6, subsurf=2)
        tex = bpy.data.textures.new('TW%d' % i, 'CLOUDS')
        tex.noise_scale = 0.05
        dm = b.modifiers.new('Disp', 'DISPLACE')
        dm.texture = tex
        dm.strength = 0.003
        box('Border', (w + 0.002, 0.03, hgt * 0.98), (0, -d * 0.25, z + hgt / 2), band, bevel=0.02, segments=5, subsurf=1)
        z += hgt
    text(name, 0.05, (0, -0.215 / 2 + 0.0, z + 0.0012), (0, 0, 0), thread('Th', thread_color))
    eucalyptus(0.30, -0.12, R(110))
    camera((0, -0.70, 0.55), (0, 0, 0.10), 55)


def spa_box(name='Salma', color2='B5C4AE'):
    reset()
    studio_set()
    kraft = plain('Kraft', 'AE9C88', 0.85)
    paper = plain('Paper', 'F1EBE1', 0.9)
    box('Box', (0.52, 0.40, 0.08), (0, 0, 0.04), kraft, bevel=0.004)
    box('Inner', (0.50, 0.38, 0.002), (0, 0, 0.078), paper)
    for p in folded_robe(-0.09, 0.0, 0, 'F6F3EE', name, GOLD, scale=0.78):
        p.location.z += 0.079
    # rolled towel + candle
    cylinder('Roll', 0.045, 0.14, (0.17, 0.08, 0.125), fabric('Roll', color2), rot=(0, R(90), 0))
    cylinder('Jar', 0.04, 0.07, (0.17, -0.09, 0.115), glass('Jar', 0.15, tint='F2EBDD'))
    cylinder('Wax', 0.036, 0.055, (0.17, -0.09, 0.108), plain('Wax', 'EFE6D6', 0.6))
    bpy.ops.mesh.primitive_uv_sphere_add(radius=0.006, location=(0.17, -0.09, 0.145))
    fl = bpy.context.active_object
    fl.scale = (1, 1, 2.2)
    fl.data.materials.append(emission('Flame', 'FFB54D', 40))
    point_light((0.17, -0.09, 0.16), 2, 'FFB54D')
    camera((0, -0.55, 0.70), (0, 0, 0.06), 50)


# ---------------------------------------------------------------------------------------------------------- LED

def led_base(w=0.20, d=0.06, h=0.045, led='FFC978'):
    box('Base', (w, d, h), (0, 0, h / 2), wood('BaseWood', '8A5A32', '3E2414', 10), bevel=0.004)
    box('Slot', (w * 0.82, 0.006, 0.002), (0, 0, h + 0.0005), emission('Strip', led, 10))
    cylinder('Button', 0.004, 0.003, (w * 0.4, -d / 2 - 0.0005, h * 0.45), plain('Btn', '222222', 0.4), rot=(R(90), 0, 0), verts=24)


def led_plaque(led='FFC978', img_names='Salma & Omar', img_date='14 · 02 · 2026'):
    reset()
    night_set()
    led_base(led=led)
    img = artwork.engraving('plaque_' + led, img_names, img_date, 'arch')
    w, hgt = 0.15, 0.20
    pts = [(-w / 2, 0), (w / 2, 0), (w / 2, hgt * 0.72)]
    for i in range(1, 24):
        a = math.pi * i / 24
        pts.append((math.cos(a) * w / 2, hgt * 0.72 + math.sin(a) * hgt * 0.28))
    pts.append((-w / 2, hgt * 0.72))
    plate_from_points('Plate', pts, 0.004, (0, 0, 0.044), engraved_acrylic('Acr', img, led, 3.5, (-w / 2, w / 2, 0, hgt)))
    point_light((0, -0.01, 0.06), 1.2, led, 0.02)
    point_light((0, 0.0, 0.16), 0.6, led, 0.05)
    camera((0.06, -0.56, 0.22), (0, 0, 0.13), 60)


def led_heart(led='FF5FA8', names='Pour toi, Salma', note='Je t’aime'):
    reset()
    night_set()
    led_base(0.17, 0.055, 0.04, led)
    img = artwork.engraving('heart_' + led, names, '', 'heart')
    hp = heart_points(0.19, cy=0.0)
    xs, ys = [p[0] for p in hp], [p[1] for p in hp]
    plate_from_points('Heart', hp, 0.004, (0, 0, 0.135), engraved_acrylic('AcrH', img, led, 3.5, (min(xs), max(xs), min(ys), max(ys))))
    text(note, 0.012, (0, -0.0281, 0.02), (R(90), 0, 0), plain('Engr', '3A2414', 0.7), font='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', extrude=0.0002, bevel=0)
    point_light((0, -0.01, 0.055), 1.2, led, 0.02)
    point_light((0, 0, 0.15), 0.6, led, 0.05)
    camera((0.05, -0.50, 0.19), (0, 0, 0.12), 60)


def led_moon(led='FFE3B0', label='Notre lune · 2026'):
    reset()
    night_set()
    img = artwork.moon_photo('moon_' + led, label)
    bpy.ops.mesh.primitive_uv_sphere_add(segments=128, ring_count=64, radius=0.075, location=(0, 0, 0.105))
    s = bpy.context.active_object
    bpy.ops.object.shade_smooth()
    sub = s.modifiers.new('Sub', 'SUBSURF')
    sub.levels = 1
    sub.render_levels = 2
    tex = bpy.data.textures.new('Craters', 'VORONOI')
    tex.noise_scale = 0.12
    dm = s.modifiers.new('Disp', 'DISPLACE')
    dm.texture = tex
    dm.strength = 0.0025
    m = bpy.data.materials.new('Moon')
    m.use_nodes = True
    n, l = m.node_tree.nodes, m.node_tree.links
    p = n['Principled BSDF']
    p.inputs['Base Color'].default_value = hexrgb('E9DFC9')
    p.inputs['Roughness'].default_value = 0.8
    noise = n.new('ShaderNodeTexNoise')
    noise.inputs['Scale'].default_value = 18
    noise.inputs['Detail'].default_value = 8
    ramp = n.new('ShaderNodeValToRGB')
    ramp.color_ramp.elements[0].color = hexrgb('8F826B')
    ramp.color_ramp.elements[1].color = hexrgb('FFF6E4')
    l.new(noise.outputs['Fac'], ramp.inputs['Fac'])
    # the photo, seen through the shell (front, camera side)
    tc = n.new('ShaderNodeTexCoord')
    sep = n.new('ShaderNodeSeparateXYZ')
    comb = n.new('ShaderNodeCombineXYZ')
    l.new(tc.outputs['Generated'], sep.inputs[0])
    l.new(sep.outputs['X'], comb.inputs['X'])
    l.new(sep.outputs['Z'], comb.inputs['Y'])
    im = n.new('ShaderNodeTexImage')
    im.image = bpy.data.images.load(img)
    im.extension = 'CLIP'
    l.new(comb.outputs[0], im.inputs['Vector'])
    mul = n.new('ShaderNodeMix')
    mul.data_type = 'RGBA'
    mul.blend_type = 'MULTIPLY'
    mul.inputs['Factor'].default_value = 1.0
    l.new(ramp.outputs['Color'], mul.inputs['A'])
    l.new(im.outputs['Color'], mul.inputs['B'])
    l.new(mul.outputs['Result'], p.inputs['Base Color'])
    l.new(mul.outputs['Result'], p.inputs['Emission Color'])
    p.inputs['Emission Strength'].default_value = 2.4
    s.data.materials.append(m)
    # wooden cradle
    cylinder('Stand', 0.05, 0.02, (0, 0, 0.01), wood('StandW', 'A4774A', '5C3B22', 12), bevel=0.003)
    bpy.ops.mesh.primitive_torus_add(major_radius=0.034, minor_radius=0.006, location=(0, 0, 0.026))
    bpy.context.active_object.data.materials.append(wood('StandW2', 'A4774A', '5C3B22', 12))
    point_light((0, -0.02, 0.10), 3.0, led, 0.05)
    camera((0.0, -0.52, 0.16), (0, 0, 0.10), 60)


def led_name(name='Lina', led='FF5FA8'):
    reset()
    night_set(wall='1A1A20')
    acr = glass('Board', 0.03)
    box('Board', (0.36, 0.006, 0.22), (0, 0.02, 0.17), acr, bevel=0.003)
    for x, z in ((-0.165, 0.265), (0.165, 0.265), (-0.165, 0.075), (0.165, 0.075)):
        cylinder('Std', 0.006, 0.02, (x, 0.012, z), plain('Steel', 'C9CDD2', 0.25, 1.0), rot=(R(90), 0, 0), verts=24)
    tube = text(name, 0.13, (0, 0.012, 0.17), (R(90), 0, 0), emission('Neon', led, 18), extrude=0.0, bevel=0.0035)
    tube.data.offset = -0.001
    for x, z, sz in ((-0.12, 0.23, 0.03), (0.13, 0.22, 0.024), (0.12, 0.11, 0.018)):
        star = []
        for i in range(10):
            a = math.pi / 2 + i * math.pi / 5
            r = sz if i % 2 == 0 else sz * 0.42
            star.append((math.cos(a) * r, math.sin(a) * r))
        plate_from_points('Star', star, 0.003, (x, 0.013, z), emission('StarN', led, 14))
    box('Shade', (0.22, 0.05, 0.02), (0, 0.02, 0.01), plain('Cap', '1E1E22', 0.4), bevel=0.003)
    point_light((0, -0.08, 0.17), 4, led, 0.1)
    camera((0.0, -0.62, 0.20), (0, 0, 0.16), 55)


def led_lightbox(title='Salma & Omar', line='Depuis le 14 février 2022'):
    reset()
    night_set(table='4A3726', wall='1E1D22')
    img = artwork.lightbox_print('lightbox', title, line)
    box('Frame', (0.24, 0.045, 0.31), (0, 0.0, 0.155), plain('FrameBlack', '161618', 0.35), bevel=0.003)
    box('Panel', (0.215, 0.004, 0.285), (0, -0.0226, 0.155), image_emission('Print', img, 2.6))
    point_light((0, -0.12, 0.16), 1.5, 'FFE8C2', 0.15)
    area_light((-0.6, -0.6, 0.6), (0, 0, 0.15), 4, 0.8, 'FFE8D0')
    camera((0.12, -0.70, 0.24), (0, 0, 0.15), 55)


def led_crystal(led='DDF3FF', label='Salma & Omar'):
    reset()
    night_set(table='202024', wall='111114')
    box('LEDBase', (0.10, 0.10, 0.03), (0, 0, 0.015), plain('BaseBlack', '141416', 0.3, 0.2), bevel=0.004)
    box('LEDTop', (0.085, 0.085, 0.001), (0, 0, 0.0305), emission('LedTop', led, 25))
    box('Cube', (0.08, 0.08, 0.08), (0, 0, 0.071), glass('Crystal', 0.0, 1.52), bevel=0.003, segments=3)
    img = artwork.crystal_points('crystal', label)
    bpy.ops.mesh.primitive_plane_add(size=1, location=(0, 0, 0.071), rotation=(R(90), 0, 0))
    pl = bpy.context.active_object
    pl.scale = (0.066, 0.066, 1)
    m = bpy.data.materials.new('Engr')
    m.use_nodes = True
    n, l = m.node_tree.nodes, m.node_tree.links
    n.remove(n['Principled BSDF'])
    tc = n.new('ShaderNodeTexCoord')
    im = n.new('ShaderNodeTexImage')
    im.image = bpy.data.images.load(img)
    l.new(tc.outputs['UV'], im.inputs['Vector'])
    em = n.new('ShaderNodeEmission')
    em.inputs['Color'].default_value = hexrgb('FFFFFF')
    em.inputs['Strength'].default_value = 3
    tr = n.new('ShaderNodeBsdfTransparent')
    mix = n.new('ShaderNodeMixShader')
    l.new(im.outputs['Color'], mix.inputs['Fac'])
    l.new(tr.outputs[0], mix.inputs[1])
    l.new(em.outputs[0], mix.inputs[2])
    l.new(mix.outputs[0], n['Material Output'].inputs['Surface'])
    pl.data.materials.append(m)
    point_light((0, 0, 0.05), 1.5, led, 0.03)
    camera((0.10, -0.36, 0.16), (0, 0, 0.065), 60)


SHOTS = {
    # key-n: callable
    'robe_couple_set-1': lambda: robe_couple(1),
    'robe_couple_set-2': lambda: robe_couple(2),
    'robe_couple_set-3': lambda: (robe_single('F6F3EE', 'Salma', GOLD, hood=False, closeup=True)),
    'robe_hooded_terry-1': lambda: robe_single('C9CBD0', 'Yasmine', GOLD),
    'robe_hooded_terry-2': lambda: robe_single('2E3B5B', 'Karim', GOLD),
    'robe_hooded_terry-3': lambda: robe_single('F6F3EE', 'Yasmine', GOLD, closeup=True),
    'robe_kids_hooded-1': lambda: robe_single('A9CFEA', 'Adam', 'FFFFFF', ears=True, scale=0.75),
    'robe_kids_hooded-2': lambda: robe_single('F2C1CC', 'Lina', 'FFFFFF', ears=True, scale=0.75),
    'robe_kids_hooded-3': lambda: robe_single('A9CFEA', 'Adam', 'FFFFFF', ears=True, scale=0.75, closeup=True),
    'robe_satin_bride-1': lambda: robe_single('EBC3C3', 'Mariée', 'FFFFFF', 'satin', hood=False, surface='F1E6E3'),
    'robe_satin_bride-2': lambda: robe_single('F6F3EE', 'Salma', GOLD, 'satin', hood=False, surface='F1E6E3'),
    'robe_satin_bride-3': lambda: robe_single('E9D5B0', 'Mariée', 'FFFFFF', 'satin', hood=False, closeup=True, surface='F1E6E3'),
    'towel_set_embroidered-1': lambda: towels(),
    'towel_set_embroidered-2': lambda: towels('B5C4AE', 'F6F3EE', 'S & O', 'FFFFFF'),
    'box_spa-1': lambda: spa_box(),
    'box_spa-2': lambda: spa_box('Maman', 'F2C1CC'),
    'led_photo_night-1': lambda: led_plaque(),
    'led_photo_night-2': lambda: led_plaque('4FB8FF', 'Adam & Inès', '03 · 09 · 2025'),
    'led_photo_night-3': lambda: led_plaque('B074FF'),
    'led_moon_photo-1': lambda: led_moon(),
    'led_moon_photo-2': lambda: led_moon('FFC4DD', 'Je t’aime'),
    'led_heart_her-1': lambda: led_heart(),
    'led_heart_her-2': lambda: led_heart('FFC978', 'Pour toi, maman', 'Merci'),
    'led_name_night-1': lambda: led_name('Lina'),
    'led_name_night-2': lambda: led_name('Adam', '4FB8FF'),
    'led_name_night-3': lambda: led_name('Yasmine', 'FFC978'),
    'led_lightbox_photo-1': lambda: led_lightbox(),
    'led_lightbox_photo-2': lambda: led_lightbox('Famille Alaoui', 'Marrakech · été 2025'),
    'led_crystal_3d-1': lambda: led_crystal(),
    'led_crystal_3d-2': lambda: led_crystal('B074FF', 'Mamie & Papi'),
}

if __name__ == '__main__':
    argv = sys.argv[1:]
    out = argv[0] if argv else os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), 'resources', 'template-media', 'images')
    os.makedirs(out, exist_ok=True)
    wanted = argv[1:] or list(SHOTS)
    for key in wanted:
        SHOTS[key]()
        render(os.path.join(out, key + '.png'))
        print('rendered', key, flush=True)
