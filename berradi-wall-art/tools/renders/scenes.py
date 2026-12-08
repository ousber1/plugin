"""
BERRADI WALL ART — photorealistic product renders for the v3.4 templates (Blender / Cycles).

Development tool, never needed by the shop: it writes resources/template-media/images/<key>-<n>.jpg, which the
application copies into the product gallery. Everything is modelled here (no third-party photos or models).

    python3.11 -m venv bl && bl/bin/pip install bpy
    bl/bin/python tools/renders/scenes.py [out_dir] [scene ...]
"""
import math
import os
import sys

import bpy
from mathutils import Vector

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
FONT_SCRIPT = os.path.join(HERE, 'fonts', 'script.ttf')
FONT_SERIF = '/usr/share/fonts/truetype/dejavu/DejaVuSerif-BoldItalic.ttf'
SIZE = int(os.environ.get('RENDER_SIZE', '1000'))
SAMPLES = int(os.environ.get('RENDER_SAMPLES', '96'))


def hexrgb(h, a=1.0):
    h = h.lstrip('#')
    srgb = [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
    lin = [c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in srgb]
    return (*lin, a)


# ---------------------------------------------------------------------------------------------------------- setup

def reset():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    sc = bpy.context.scene
    sc.render.engine = 'CYCLES'
    sc.cycles.device = 'CPU'
    sc.cycles.samples = SAMPLES
    sc.cycles.use_denoising = True
    sc.cycles.max_bounces = 10
    sc.cycles.transmission_bounces = 10
    sc.render.resolution_x = SIZE
    sc.render.resolution_y = SIZE
    sc.render.film_transparent = False
    sc.render.image_settings.file_format = 'PNG'
    try:
        sc.view_settings.view_transform = 'AgX'
        sc.view_settings.look = 'AgX - Medium High Contrast'
    except TypeError:
        pass
    world = bpy.data.worlds.new('World')
    sc.world = world
    world.use_nodes = True
    return sc


def world_color(color, strength=1.0):
    bg = bpy.context.scene.world.node_tree.nodes['Background']
    bg.inputs[0].default_value = hexrgb(color)
    bg.inputs[1].default_value = strength


def camera(loc, target, lens=60):
    cam = bpy.data.cameras.new('Cam')
    cam.lens = lens
    obj = bpy.data.objects.new('Cam', cam)
    bpy.context.collection.objects.link(obj)
    obj.location = loc
    d = Vector(target) - Vector(loc)
    obj.rotation_euler = d.to_track_quat('-Z', 'Y').to_euler()
    bpy.context.scene.camera = obj
    cam.dof.use_dof = True
    cam.dof.focus_distance = d.length
    cam.dof.aperture_fstop = 5.6
    return obj


def area_light(loc, target, power, size=1.0, color='FFFFFF'):
    l = bpy.data.lights.new('Area', 'AREA')
    l.energy = power
    l.size = size
    l.color = hexrgb(color)[:3]
    o = bpy.data.objects.new('Area', l)
    bpy.context.collection.objects.link(o)
    o.location = loc
    o.rotation_euler = (Vector(target) - Vector(loc)).to_track_quat('-Z', 'Y').to_euler()
    return o


def point_light(loc, power, color='FFFFFF', radius=0.05):
    l = bpy.data.lights.new('Point', 'POINT')
    l.energy = power
    l.color = hexrgb(color)[:3]
    l.shadow_soft_size = radius
    o = bpy.data.objects.new('Point', l)
    bpy.context.collection.objects.link(o)
    o.location = loc
    # light only: never seen through the acrylic / glass or in reflections
    for attr in ('visible_camera', 'visible_glossy', 'visible_transmission'):
        if hasattr(o, attr):
            setattr(o, attr, False)
    return o


# ---------------------------------------------------------------------------------------------------------- materials

def mat(name):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    return m, m.node_tree.nodes, m.node_tree.links, m.node_tree.nodes['Principled BSDF']


def set_in(node, name, value):
    if name in node.inputs:
        node.inputs[name].default_value = value


def plain(name, color, rough=0.5, metal=0.0, coat=0.0):
    m, n, l, p = mat(name)
    set_in(p, 'Base Color', hexrgb(color))
    set_in(p, 'Roughness', rough)
    set_in(p, 'Metallic', metal)
    set_in(p, 'Coat Weight', coat)
    return m


def fabric(name, color, kind='terry'):
    """Terry / waffle / satin cloth: fine bump, sheen."""
    m, n, l, p = mat(name)
    set_in(p, 'Base Color', hexrgb(color))
    tc = n.new('ShaderNodeTexCoord')
    if kind == 'satin':
        set_in(p, 'Roughness', 0.28)
        set_in(p, 'Sheen Weight', 0.3)
        set_in(p, 'Specular IOR Level', 0.7)
        set_in(p, 'Anisotropic', 0.6)
        wave = n.new('ShaderNodeTexWave')
        wave.inputs['Scale'].default_value = 3.0
        wave.inputs['Distortion'].default_value = 6.0
        bump = n.new('ShaderNodeBump')
        bump.inputs['Strength'].default_value = 0.08
        l.new(tc.outputs['Object'], wave.inputs['Vector'])
        l.new(wave.outputs['Fac'], bump.inputs['Height'])
        l.new(bump.outputs['Normal'], p.inputs['Normal'])
        return m
    set_in(p, 'Roughness', 0.95)
    set_in(p, 'Sheen Weight', 1.0)
    set_in(p, 'Sheen Roughness', 0.45)
    set_in(p, 'Sheen Tint', hexrgb('FFFFFF'))
    noise = n.new('ShaderNodeTexNoise')
    noise.inputs['Scale'].default_value = 320.0 if kind == 'terry' else 220.0
    noise.inputs['Detail'].default_value = 6.0
    noise.inputs['Roughness'].default_value = 0.7
    bump = n.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value = 1.0
    bump.inputs['Distance'].default_value = 0.004
    l.new(tc.outputs['Object'], noise.inputs['Vector'])
    h = noise.outputs['Fac']
    if kind == 'waffle':
        tex = n.new('ShaderNodeTexChecker')
        tex.inputs['Scale'].default_value = 60.0
        mix = n.new('ShaderNodeMath')
        mix.operation = 'ADD'
        l.new(tc.outputs['Object'], tex.inputs['Vector'])
        l.new(tex.outputs['Fac'], mix.inputs[0])
        l.new(noise.outputs['Fac'], mix.inputs[1])
        h = mix.outputs[0]
    l.new(h, bump.inputs['Height'])
    l.new(bump.outputs['Normal'], p.inputs['Normal'])
    # slight colour variation
    ramp = n.new('ShaderNodeValToRGB')
    ramp.color_ramp.elements[0].color = tuple(c * 0.86 for c in hexrgb(color)[:3]) + (1,)
    ramp.color_ramp.elements[1].color = hexrgb(color)
    l.new(noise.outputs['Fac'], ramp.inputs['Fac'])
    l.new(ramp.outputs['Color'], p.inputs['Base Color'])
    return m


def thread(name, color):
    m, n, l, p = mat(name)
    set_in(p, 'Base Color', hexrgb(color))
    set_in(p, 'Roughness', 0.32)
    set_in(p, 'Sheen Weight', 0.5)
    set_in(p, 'Anisotropic', 0.7)
    set_in(p, 'Metallic', 0.55 if color.upper() in ('C9A14A', 'B8BEC6') else 0.0)
    tc = n.new('ShaderNodeTexCoord')
    wave = n.new('ShaderNodeTexWave')
    wave.inputs['Scale'].default_value = 900.0
    wave.inputs['Distortion'].default_value = 1.0
    bump = n.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value = 0.6
    l.new(tc.outputs['Object'], wave.inputs['Vector'])
    l.new(wave.outputs['Fac'], bump.inputs['Height'])
    l.new(bump.outputs['Normal'], p.inputs['Normal'])
    return m


def wood(name, light='B98A57', dark='6B4426', scale=8.0):
    m, n, l, p = mat(name)
    tc = n.new('ShaderNodeTexCoord')
    mp = n.new('ShaderNodeMapping')
    mp.inputs['Scale'].default_value = (1.0, 14.0, 1.0)
    wave = n.new('ShaderNodeTexWave')
    wave.wave_type = 'RINGS'
    wave.inputs['Scale'].default_value = scale
    wave.inputs['Distortion'].default_value = 6.0
    wave.inputs['Detail'].default_value = 3.0
    ramp = n.new('ShaderNodeValToRGB')
    ramp.color_ramp.elements[0].color = hexrgb(dark)
    ramp.color_ramp.elements[1].color = hexrgb(light)
    l.new(tc.outputs['Object'], mp.inputs['Vector'])
    l.new(mp.outputs['Vector'], wave.inputs['Vector'])
    l.new(wave.outputs['Fac'], ramp.inputs['Fac'])
    l.new(ramp.outputs['Color'], p.inputs['Base Color'])
    bump = n.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value = 0.15
    l.new(wave.outputs['Fac'], bump.inputs['Height'])
    l.new(bump.outputs['Normal'], p.inputs['Normal'])
    set_in(p, 'Roughness', 0.45)
    set_in(p, 'Coat Weight', 0.3)
    return m


def glass(name, rough=0.02, ior=1.49, tint='FFFFFF'):
    m, n, l, p = mat(name)
    set_in(p, 'Base Color', hexrgb(tint))
    set_in(p, 'Transmission Weight', 1.0)
    set_in(p, 'Roughness', rough)
    set_in(p, 'IOR', ior)
    return m


def emission(name, color, strength):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    n = m.node_tree.nodes
    n.remove(n['Principled BSDF'])
    e = n.new('ShaderNodeEmission')
    e.inputs['Color'].default_value = hexrgb(color)
    e.inputs['Strength'].default_value = strength
    m.node_tree.links.new(e.outputs[0], n['Material Output'].inputs['Surface'])
    return m


def engraved_acrylic(name, image_path, glow, strength=7.0, bounds=(-0.075, 0.075, 0.0, 0.2)):
    """Clear acrylic whose engraved lines (white in the image, mapped on the generated box coordinates) glow."""
    m, n, l, p = mat(name)
    set_in(p, 'Transmission Weight', 1.0)
    set_in(p, 'Roughness', 0.03)
    set_in(p, 'IOR', 1.49)
    out = n['Material Output']
    tc = n.new('ShaderNodeTexCoord')
    mp = n.new('ShaderNodeMapping')
    x0, x1, y0, y1 = bounds
    # image (0..1) over the plate: u = (x - x0) / (x1 - x0), v = (y - y0) / (y1 - y0)
    mp.inputs['Scale'].default_value = (1 / (x1 - x0), 1 / (y1 - y0), 1)
    mp.inputs['Location'].default_value = (-x0 / (x1 - x0), -y0 / (y1 - y0), 0)
    l.new(tc.outputs['Object'], mp.inputs['Vector'])
    img = n.new('ShaderNodeTexImage')
    img.image = bpy.data.images.load(image_path)
    img.extension = 'CLIP'
    l.new(mp.outputs['Vector'], img.inputs['Vector'])
    em = n.new('ShaderNodeEmission')
    em.inputs['Color'].default_value = hexrgb(glow)
    em.inputs['Strength'].default_value = strength
    mix = n.new('ShaderNodeMixShader')
    l.new(img.outputs['Color'], mix.inputs['Fac'])
    l.new(p.outputs[0], mix.inputs[1])
    l.new(em.outputs[0], mix.inputs[2])
    l.new(mix.outputs[0], out.inputs['Surface'])
    return m


def image_emission(name, image_path, strength=2.0, mapping='generated_xz'):
    m = bpy.data.materials.new(name)
    m.use_nodes = True
    n = m.node_tree.nodes
    l = m.node_tree.links
    n.remove(n['Principled BSDF'])
    tc = n.new('ShaderNodeTexCoord')
    img = n.new('ShaderNodeTexImage')
    img.image = bpy.data.images.load(image_path)
    img.extension = 'CLIP'
    if mapping == 'uv':
        l.new(tc.outputs['UV'], img.inputs['Vector'])
    else:
        sep = n.new('ShaderNodeSeparateXYZ')
        comb = n.new('ShaderNodeCombineXYZ')
        l.new(tc.outputs['Generated'], sep.inputs[0])
        l.new(sep.outputs['X'], comb.inputs['X'])
        l.new(sep.outputs['Z'], comb.inputs['Y'])
        l.new(comb.outputs[0], img.inputs['Vector'])
    e = n.new('ShaderNodeEmission')
    e.inputs['Strength'].default_value = strength
    l.new(img.outputs['Color'], e.inputs['Color'])
    l.new(e.outputs[0], n['Material Output'].inputs['Surface'])
    return m


# ---------------------------------------------------------------------------------------------------------- geometry

def link(obj):
    bpy.context.collection.objects.link(obj)
    return obj


def box(name, size, loc, material=None, bevel=0.0, segments=4, rot=(0, 0, 0), subsurf=0):
    bpy.ops.mesh.primitive_cube_add(size=1, location=loc, rotation=rot)
    o = bpy.context.active_object
    o.name = name
    o.scale = size
    bpy.ops.object.transform_apply(scale=True)
    if bevel > 0:
        b = o.modifiers.new('Bevel', 'BEVEL')
        b.width = bevel
        b.segments = segments
        b.limit_method = 'NONE'
    if subsurf:
        s = o.modifiers.new('Sub', 'SUBSURF')
        s.levels = subsurf
        s.render_levels = subsurf
    if material:
        o.data.materials.append(material)
    bpy.ops.object.shade_smooth()
    return o


def cylinder(name, r, depth, loc, material=None, verts=96, rot=(0, 0, 0), bevel=0.0):
    bpy.ops.mesh.primitive_cylinder_add(vertices=verts, radius=r, depth=depth, location=loc, rotation=rot)
    o = bpy.context.active_object
    o.name = name
    if bevel:
        b = o.modifiers.new('Bevel', 'BEVEL')
        b.width = bevel
        b.segments = 3
        b.limit_method = 'ANGLE'
    if material:
        o.data.materials.append(material)
    bpy.ops.object.shade_smooth()
    return o


def floor(material, size=20):
    bpy.ops.mesh.primitive_plane_add(size=size, location=(0, 0, 0))
    o = bpy.context.active_object
    o.data.materials.append(material)
    return o


def backdrop(material, z0=0.0, y=1.2, size=8):
    """Curved studio sweep."""
    bpy.ops.mesh.primitive_plane_add(size=size, location=(0, y, size / 2 + z0), rotation=(math.radians(90), 0, 0))
    o = bpy.context.active_object
    o.data.materials.append(material)
    return o


def text(body, size, loc, rot, material, font=None, extrude=0.0006, bevel=0.0003, align='CENTER'):
    cu = bpy.data.curves.new('T', 'FONT')
    cu.body = body
    cu.size = size
    cu.align_x = align
    cu.align_y = 'CENTER'
    cu.extrude = extrude
    cu.bevel_depth = bevel
    cu.bevel_resolution = 2
    path = font or (FONT_SCRIPT if os.path.exists(FONT_SCRIPT) else FONT_SERIF)
    cu.font = bpy.data.fonts.load(path)
    o = link(bpy.data.objects.new('T', cu))
    o.location = loc
    o.rotation_euler = rot
    o.data.materials.append(material)
    return o


def plate_from_points(name, pts2d, thickness, loc, material, rot=(math.radians(90), 0, 0)):
    """Flat shape (x, y points) extruded: acrylic plates."""
    cu = bpy.data.curves.new(name, 'CURVE')
    cu.dimensions = '2D'
    cu.fill_mode = 'BOTH'
    cu.extrude = thickness / 2
    sp = cu.splines.new('POLY')
    sp.points.add(len(pts2d) - 1)
    for i, (x, y) in enumerate(pts2d):
        sp.points[i].co = (x, y, 0, 1)
    sp.use_cyclic_u = True
    o = link(bpy.data.objects.new(name, cu))
    o.data.materials.append(material)
    # as a mesh: reliable texture space (generated coordinates = the shape's bounding box)
    bpy.ops.object.select_all(action='DESELECT')
    o.select_set(True)
    bpy.context.view_layer.objects.active = o
    bpy.ops.object.convert(target='MESH')
    o = bpy.context.active_object
    o.location = loc
    o.rotation_euler = rot
    bv = o.modifiers.new('Bevel', 'BEVEL')
    bv.width = min(0.0008, thickness * 0.2)
    bv.segments = 2
    bv.limit_method = 'ANGLE'
    return o


def heart_points(w, n=120, cy=0.0):
    pts = []
    for i in range(n):
        t = 2 * math.pi * i / n
        x = 16 * math.sin(t) ** 3
        y = 13 * math.cos(t) - 5 * math.cos(2 * t) - 2 * math.cos(3 * t) - math.cos(4 * t)
        pts.append((x * w / 34, y * w / 34 + cy))
    return pts


def render(path):
    bpy.context.scene.render.filepath = path
    bpy.ops.render.render(write_still=True)
