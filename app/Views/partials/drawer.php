<?php
/** Configuration + script du tiroir-caisse (inclus par les layouts si l'utilisateur a pos.drawer). */
$drawerCfg = [
    'mode'   => (string) setting('drawer_mode', 'serial'),
    'pin'    => (int) setting('drawer_pin', 0),
    'baud'   => (int) setting('drawer_baud', 9600),
    'logUrl' => url('pos/drawer'),
    'csrf'   => csrf_token(),
];
?>
<script type="application/json" id="drawerConfig"><?= json_encode($drawerCfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(asset('js/drawer.js')) ?>"></script>
