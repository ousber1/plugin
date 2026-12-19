<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, DB, Optimizer, PageCache, SearchEngines, Settings, Tools, Ux};

/** Admin: StatCounter-style visitor reports and heatmaps, speed & optimisation tools, user-experience tools. */
final class AdminGrowth
{
    public const STAT_TABS = ['log' => 'Visitor log', 'recent' => 'Recent pageloads', 'pages' => 'Popular pages', 'entry' => 'Entry & exit', 'came' => 'Came from', 'keywords' => 'Keywords', 'exit' => 'Exit links', 'downloads' => 'Downloads', 'returning' => 'Returning visits', 'system' => 'Systems & screens'];

    // ------------------------------------------------------------ Stats

    public static function stats(): void
    {
        Auth::requireAdmin();
        [$from, $to, $label, $key] = AdminInsights::range();
        $tab = array_key_exists(query('tab'), self::STAT_TABS) ? query('tab') : 'log';
        $w   = 'ts BETWEEN ? AND ?';
        $p   = [$from, $to];
        $v   = ['tab' => $tab, 'from' => $from, 'to' => $to, 'label' => $label, 'key' => $key];
        switch ($tab) {
            case 'log':
                $where = $w;
                $args  = $p;
                foreach (['country' => 'country', 'device' => 'device', 'source' => 'source', 'browser' => 'browser'] as $q => $col) {
                    if (query($q) !== '') {
                        $where .= " AND sid IN (SELECT sid FROM visits WHERE $w AND $col = ?)";
                        array_push($args, $from, $to, query($q));
                    }
                }
                if (query('q') !== '') {
                    $where .= " AND sid IN (SELECT sid FROM visits WHERE $w AND (path LIKE ? OR ip LIKE ? OR ref_host LIKE ?))";
                    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], query('q')) . '%';
                    array_push($args, $from, $to, $like, $like, $like);
                }
                if (query('returning')) {
                    $where .= ' AND vid IN (SELECT vid FROM visits GROUP BY vid HAVING COUNT(DISTINCT sid) > 1)';
                }
                if (query('customers')) {
                    $where .= ' AND sid IN (SELECT sid FROM visits WHERE user_id IS NOT NULL)';
                }
                $page  = max(1, (int) query('page', '1'));
                $total = (int) DB::val("SELECT COUNT(DISTINCT sid) FROM visits WHERE $where", $args);
                $sess  = DB::all("SELECT sid, vid, MIN(ts) start, MAX(ts) last, COUNT(*) pv, MAX(is_new) is_new, MAX(user_id) uid, MAX(scroll) scroll,
                    TIMESTAMPDIFF(SECOND, MIN(ts), MAX(ts)) + MAX(dur) dur FROM visits WHERE $where GROUP BY sid, vid ORDER BY last DESC LIMIT 40 OFFSET " . (($page - 1) * 40), $args);
                $sids  = array_column($sess, 'sid');
                $vids  = array_values(array_unique(array_column($sess, 'vid')));
                $paths = [];
                $first = [];
                if ($sids) {
                    $in = implode(',', array_fill(0, count($sids), '?'));
                    foreach (DB::all("SELECT id, sid, ts, path, title, dur, is_entry, source, medium, ref_host, ref_url, campaign, device, browser, os, country, lang, screen, ip FROM visits WHERE sid IN ($in) ORDER BY id", $sids) as $r) {
                        $paths[$r['sid']][] = $r;
                        if (!isset($first[$r['sid']]) || $r['is_entry']) {
                            $first[$r['sid']] = $first[$r['sid']] ?? $r;
                            if ($r['is_entry']) {
                                $first[$r['sid']] = $r;
                            }
                        }
                    }
                }
                $visitsBy = [];
                if ($vids) {
                    $in = implode(',', array_fill(0, count($vids), '?'));
                    foreach (DB::all("SELECT vid, COUNT(DISTINCT sid) n FROM visits WHERE vid IN ($in) GROUP BY vid", $vids) as $r) {
                        $visitsBy[$r['vid']] = (int) $r['n'];
                    }
                }
                $uids = array_filter(array_column($sess, 'uid'));
                $users = $uids ? array_column(DB::all('SELECT id, name, email FROM users WHERE id IN (' . implode(',', array_map('intval', $uids)) . ')'), null, 'id') : [];
                $v += ['sessions' => $sess, 'paths' => $paths, 'first' => $first, 'visitsBy' => $visitsBy, 'users' => $users, 'page' => $page, 'pages' => (int) ceil($total / 40), 'total' => $total,
                    'countries' => DB::all("SELECT country, COUNT(*) n FROM visits WHERE $w AND country <> '' GROUP BY country ORDER BY n DESC LIMIT 40", $p),
                    'sourcesList' => DB::all("SELECT source, COUNT(*) n FROM visits WHERE $w AND is_entry = 1 AND source <> '' GROUP BY source ORDER BY n DESC LIMIT 30", $p)];
                break;
            case 'recent':
                $v['rows'] = DB::all("SELECT * FROM visits WHERE $w ORDER BY id DESC LIMIT 150", $p);
                break;
            case 'pages':
            case 'entry':
                $exits = [];
                foreach (DB::all("SELECT v.path, COUNT(*) n FROM visits v JOIN (SELECT sid, MAX(id) mid FROM visits WHERE $w GROUP BY sid) x ON x.mid = v.id GROUP BY v.path", $p) as $r) {
                    $exits[$r['path']] = (int) $r['n'];
                }
                $rows = DB::all("SELECT path, MAX(title) title, COUNT(*) pv, COUNT(DISTINCT vid) v, AVG(NULLIF(dur, 0)) t, AVG(NULLIF(scroll, 0)) sc, SUM(is_entry) entries FROM visits WHERE $w GROUP BY path ORDER BY " . ($tab === 'entry' ? 'entries' : 'pv') . ' DESC LIMIT 100', $p);
                foreach ($rows as &$r) {
                    $r['exits'] = $exits[$r['path']] ?? 0;
                }
                unset($r);
                $v['rows'] = $rows;
                $v['exitsTop'] = $exits;
                break;
            case 'came':
                $v['rows'] = DB::all("SELECT ref_url, ref_host, source, medium, COUNT(*) n, MAX(ts) last FROM visits WHERE $w AND is_entry = 1 AND ref_url <> '' GROUP BY ref_url, ref_host, source, medium ORDER BY n DESC LIMIT 200", $p);
                $v['hosts'] = DB::all("SELECT ref_host label, COUNT(*) n FROM visits WHERE $w AND is_entry = 1 AND ref_host <> '' GROUP BY ref_host ORDER BY n DESC LIMIT 20", $p);
                break;
            case 'keywords':
                $v['gsc'] = SearchEngines::googleConnected() ? SearchEngines::googlePerformance(28) : null;
                $v['bing'] = SearchEngines::bingConnected() ? SearchEngines::bingStats() : null;
                $v['campaigns'] = DB::all("SELECT campaign, source, COUNT(*) n FROM visits WHERE $w AND is_entry = 1 AND campaign <> '' GROUP BY campaign, source ORDER BY n DESC LIMIT 50", $p);
                break;
            case 'exit':
            case 'downloads':
                $v['rows'] = DB::all("SELECT target, COUNT(*) n, COUNT(DISTINCT vid) v, MAX(ts) last, GROUP_CONCAT(DISTINCT path ORDER BY path SEPARATOR ', ') pages FROM events WHERE $w AND type = ? GROUP BY target ORDER BY n DESC LIMIT 200", array_merge($p, [$tab === 'exit' ? 'out' : 'dl']));
                break;
            case 'returning':
                $v['buckets'] = DB::all("SELECT CASE WHEN n = 1 THEN '1 visit' WHEN n = 2 THEN '2 visits' WHEN n <= 5 THEN '3–5 visits' WHEN n <= 10 THEN '6–10 visits' ELSE '11+ visits' END label, COUNT(*) n, MIN(n) o FROM (SELECT vid, COUNT(DISTINCT sid) n FROM visits WHERE $w GROUP BY vid) x GROUP BY label ORDER BY o", $p);
                $v['daily'] = DB::all("SELECT DATE(ts) d, COUNT(DISTINCT IF(is_new = 1, vid, NULL)) nw, COUNT(DISTINCT vid) - COUNT(DISTINCT IF(is_new = 1, vid, NULL)) ret FROM visits WHERE $w GROUP BY d ORDER BY d", $p);
                $v['loyal'] = DB::all("SELECT vid, COUNT(DISTINCT sid) visits, COUNT(*) pv, MAX(ts) last, MAX(country) country, MAX(device) device, MAX(user_id) uid FROM visits WHERE $w GROUP BY vid HAVING visits > 1 ORDER BY visits DESC, pv DESC LIMIT 25", $p);
                break;
            case 'system':
                $g = static fn(string $col, int $lim = 12) => DB::all("SELECT $col label, COUNT(DISTINCT vid) n FROM visits WHERE $w AND $col <> '' GROUP BY $col ORDER BY n DESC LIMIT $lim", $p);
                $v += ['screens' => $g('screen', 15), 'oses' => $g('os'), 'browsers' => $g('browser'), 'devices' => $g('device', 5), 'langs' => $g('lang'), 'countries' => $g('country', 20)];
                break;
        }
        Admin::render('stats', 'stats', $v);
    }

    public static function heatmap(): void
    {
        Auth::requireAdmin();
        [$from, $to, $label, $key] = AdminInsights::range();
        $paths = DB::all("SELECT path, COUNT(*) n FROM events WHERE type = 'clk' AND ts BETWEEN ? AND ? GROUP BY path ORDER BY n DESC LIMIT 40", [$from, $to]);
        $path  = query('path') !== '' ? '/' . trim(query('path'), '/') : (string) ($paths[0]['path'] ?? '/');
        $dev   = in_array(query('device'), ['d', 't', 'm'], true) ? query('device') : 'd';
        $pts   = DB::all("SELECT x, y FROM events WHERE type = 'clk' AND path = ? AND device = ? AND ts BETWEEN ? AND ? ORDER BY id DESC LIMIT 6000", [$path, $dev, $from, $to]);
        $views = (int) DB::val('SELECT COUNT(*) FROM visits WHERE path = ? AND ts BETWEEN ? AND ? AND screen <> ""', [$path, $from, $to]);
        $reach = [];
        foreach ([25, 50, 75, 100] as $pct) {
            $reach[$pct] = $views ? (int) DB::val('SELECT COUNT(*) FROM visits WHERE path = ? AND ts BETWEEN ? AND ? AND screen <> "" AND scroll >= ?', [$path, $from, $to, $pct]) / $views * 100 : 0;
        }
        $targets = DB::all("SELECT target, COUNT(*) n FROM events WHERE type IN ('out','dl') AND path = ? AND ts BETWEEN ? AND ? GROUP BY target ORDER BY n DESC LIMIT 10", [$path, $from, $to]);
        Admin::render('heatmap', 'stats', ['paths' => $paths, 'path' => $path, 'dev' => $dev, 'points' => $pts, 'views' => $views, 'reach' => $reach, 'targets' => $targets, 'label' => $label, 'key' => $key]);
    }

    // ------------------------------------------------------------ Speed & optimisation

    public static function speed(): void
    {
        Auth::requireAdmin();
        Admin::render('speed', 'speed', [
            'psiM' => cache_get('psi-last-mobile', 0), 'psiD' => cache_get('psi-last-desktop', 0), 'hist' => cache_get('psi-history', 0) ?: [],
            'self' => cache_get('selftest-last', 0), 'cache' => PageCache::stats(), 'pendingImg' => count(Optimizer::pending()),
            'imgTotal' => DB::one("SELECT COUNT(*) n, COALESCE(SUM(size),0) bytes FROM media WHERE mime IN ('image/jpeg','image/png','image/webp')"),
            'tables' => Tools::tables(), 'gd' => Optimizer::gdReady(), 'webp' => Optimizer::webpReady(),
        ]);
    }

    public static function speedAction(): void
    {
        Auth::requireAdmin();
        $do = post('do');
        $back = 'admin/speed';
        switch ($do) {
            case 'psi':
                $path = '/' . ltrim(post('path', '/'), '/');
                $r = Tools::pageSpeed(abs_url(ltrim($path, '/')), post('strategy') === 'desktop' ? 'desktop' : 'mobile');
                flash(is_array($r) ? 'success' : 'error', is_array($r) ? 'PageSpeed test finished (' . $r['strategy'] . '): performance ' . ($r['categories']['Performance'] ?? '—') . '/100.' : $r);
                $back .= '#psi';
                break;
            case 'selftest':
                $r = Tools::selfTest('/' . ltrim(post('path', '/'), '/'));
                flash(is_array($r) ? 'success' : 'error', is_array($r) ? 'Server test finished: ' . $r['score'] . '/100, response in ' . number_format($r['ttfb'] * 1000) . ' ms.' : $r);
                $back .= '#server';
                break;
            case 'cache_save':
                Settings::set(['cache_on' => post('cache_on') ? '1' : '0', 'cache_ttl' => (string) max(60, min(86400 * 7, (int) post('cache_ttl', '3600'))), 'cache_exclude' => mb_substr(str_replace("\r", '', post('cache_exclude')), 0, 2000)]);
                PageCache::clear();
                Audit::log('speed.cache', '', ['on' => post('cache_on') ? 1 : 0]);
                flash('success', 'Page cache settings saved.');
                $back .= '#cache';
                break;
            case 'cache_clear':
                flash('success', PageCache::clear() . ' cached page(s) cleared.');
                $back .= '#cache';
                break;
            case 'opt_save':
                $pre = implode("\n", array_filter(preg_split('/\s+/', post('opt_preconnect')), static fn($u) => (bool) preg_match('#^https://[a-z0-9.-]+$#i', $u)));
                $vals = ['opt_lazy' => post('opt_lazy') ? '1' : '0', 'opt_lazy_skip' => (string) max(0, min(5, (int) post('opt_lazy_skip', '1'))), 'opt_webp' => post('opt_webp') ? '1' : '0', 'opt_minify' => post('opt_minify') ? '1' : '0',
                    'opt_preconnect' => $pre, 'img_max_width' => (string) max(640, min(4000, (int) post('img_max_width', '1920'))), 'img_quality' => (string) max(50, min(95, (int) post('img_quality', '82')))];
                if (trim(post('psi_key')) !== '') {
                    $vals['psi_key'] = trim(post('psi_key'));
                }
                Settings::set($vals);
                Audit::log('speed.optimise');
                flash('success', 'Optimisation settings saved.');
                $back .= '#optimise';
                break;
            case 'images':
                $r = Optimizer::optimise(15);
                $left = count(Optimizer::pending());
                flash($r['errors'] && !$r['done'] ? 'error' : 'success', $r['done'] . ' image(s) optimised, ' . number_format($r['saved'] / 1024) . ' KB saved' . ($left ? ' — ' . $left . ' left, click again.' : '.') . ($r['errors'] ? ' ' . implode(' ', array_slice($r['errors'], 0, 3)) : ''));
                Audit::log('speed.images', '', ['done' => $r['done']]);
                $back .= '#images';
                break;
            case 'images_restore':
                flash('success', Optimizer::restoreAll() . ' original image(s) restored.');
                Settings::set(['opt_webp' => '0']);
                Audit::log('speed.images_restore');
                $back .= '#images';
                break;
            case 'cleanup':
                $tasks = array_values(array_intersect((array) ($_POST['tasks'] ?? []), ['visits', 'events', 'notfound', 'audit', 'ratelimits', 'resets', 'notifications', 'seolog', 'revisions', 'optimize']));
                $r = Tools::cleanup($tasks, (int) post('days', '180'));
                Audit::log('speed.cleanup', '', $r);
                $n = array_sum(array_diff_key($r, ['optimize' => 1]));
                flash('success', 'Database cleaned: ' . number_format($n) . ' old row(s) removed' . (isset($r['optimize']) ? ', tables optimised' : '') . '.');
                $back .= '#database';
                break;
        }
        redirect($back);
    }

    // ------------------------------------------------------------ User experience

    public const UX_TABS = ['consent' => 'Cookie consent', 'popups' => 'Popups', 'engage' => 'Engagement', 'app' => 'Installable app', 'maint' => 'Maintenance mode', 'p404' => '404 page'];

    public static function ux(): void
    {
        Auth::requireAdmin();
        $tab = array_key_exists(query('tab'), self::UX_TABS) ? query('tab') : 'consent';
        $pops = Ux::popups();
        $stats = [];
        foreach (DB::all("SELECT target, type, COUNT(*) n FROM events WHERE type IN ('pv_pop','pc_pop','px_pop') AND ts > ? GROUP BY target, type", [gmdate('Y-m-d H:i:s', time() - 30 * 86400)]) as $r) {
            $stats[$r['target']][$r['type']] = (int) $r['n'];
        }
        $edit = null;
        if (query('edit') !== '') {
            foreach ($pops as $p) {
                if ($p['id'] === query('edit')) {
                    $edit = $p;
                }
            }
            $edit = $edit ?? Ux::POPUP_DEFAULT;
        }
        $icons = DB::all("SELECT path, name, width, height FROM media WHERE mime = 'image/png' AND width >= 192 ORDER BY id DESC LIMIT 50");
        Admin::render('ux', 'ux', ['tab' => $tab, 'popups' => $pops, 'pstats' => $stats, 'edit' => $edit, 'icons' => $icons]);
    }

    public static function uxSave(): void
    {
        Auth::requireAdmin();
        $tab = array_key_exists(post('tab'), self::UX_TABS) ? post('tab') : 'consent';
        $t = static fn(string $k, int $n = 300) => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, $n);
        $b = static fn(string $k) => post($k) ? '1' : '0';
        switch ($tab) {
            case 'consent':
                $vals = ['cookie_on' => $b('cookie_on'), 'cookie_block' => $b('cookie_block'), 'cookie_text' => $t('cookie_text', 500), 'cookie_link_text' => $t('cookie_link_text', 60), 'cookie_policy' => $t('cookie_policy', 200),
                    'cookie_accept' => $t('cookie_accept', 40) ?: 'Accept', 'cookie_reject' => $t('cookie_reject', 40) ?: 'Only necessary', 'cookie_pos' => post('cookie_pos') === 'left' ? 'left' : 'bottom'];
                if (post('cookie_reask')) {
                    $vals['cookie_version'] = (string) ((int) setting('cookie_version', '1') + 1);
                }
                Settings::set($vals);
                break;
            case 'popups':
                $pops = Ux::popups();
                $do = post('do');
                $id = post('id');
                if ($do === 'delete' || $do === 'toggle') {
                    foreach ($pops as $i => $p) {
                        if ($p['id'] === $id) {
                            if ($do === 'delete') {
                                unset($pops[$i]);
                            } else {
                                $pops[$i]['on'] = $p['on'] ? 0 : 1;
                            }
                        }
                    }
                } else {
                    $row = ['id' => preg_match('/^[a-z0-9]{8}$/', $id) ? $id : bin2hex(random_bytes(4)), 'on' => (int) (bool) post('on'), 'name' => $t('name', 80) ?: 'Popup', 'title' => $t('title', 120), 'text' => $t('text', 600),
                        'image' => $t('image', 255), 'btn' => $t('btn', 40), 'url' => $t('url', 255), 'code' => preg_replace('/[^A-Za-z0-9_-]/', '', $t('code', 40)),
                        'trigger' => in_array(post('trigger'), ['delay', 'scroll', 'exit'], true) ? post('trigger') : 'delay', 'value' => max(0, min(600, (int) post('value', '8'))),
                        'pages' => in_array(post('pages'), ['all', 'home', 'list'], true) ? post('pages') : 'all', 'paths' => $t('paths', 600),
                        'device' => in_array(post('device'), ['all', 'mobile', 'desktop'], true) ? post('device') : 'all', 'days' => max(0, min(365, (int) post('days', '7'))), 'style' => post('style') === 'bottom' ? 'bottom' : 'center'];
                    if ($row['title'] === '' && $row['text'] === '') {
                        flash('error', 'Give the popup a title or some text.');
                        redirect('admin/ux?tab=popups&edit=' . rawurlencode($id ?: 'new'));
                    }
                    $found = false;
                    foreach ($pops as $i => $p) {
                        if ($p['id'] === $row['id']) {
                            $pops[$i] = $row;
                            $found = true;
                        }
                    }
                    if (!$found) {
                        if (count($pops) >= 12) {
                            flash('error', 'You can have up to 12 popups.');
                            redirect('admin/ux?tab=popups');
                        }
                        $pops[] = $row;
                    }
                }
                Settings::set(['popups_json' => json_encode(array_values($pops), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                break;
            case 'engage':
                Settings::set(['ux_sticky_on' => $b('ux_sticky_on'), 'ux_sticky_text' => $t('ux_sticky_text', 120), 'ux_sticky_btn' => $t('ux_sticky_btn', 30), 'ux_sticky_url' => $t('ux_sticky_url', 200), 'ux_sticky_mobile' => $b('ux_sticky_mobile'),
                    'ux_backtop' => $b('ux_backtop'), 'ux_progress' => $b('ux_progress'), 'ux_contact_on' => $b('ux_contact_on'), 'ux_contact_label' => $t('ux_contact_label', 40) ?: 'Need help?', 'ux_wa_text' => $t('ux_wa_text', 200),
                    'ux_sales_on' => $b('ux_sales_on'), 'ux_sales_text' => str_contains($t('ux_sales_text', 120), '{plan}') ? $t('ux_sales_text', 120) : 'Someone just bought the {plan} plan', 'ux_sales_every' => (string) max(10, min(600, (int) post('ux_sales_every', '25')))]);
                break;
            case 'app':
                $icon = $t('pwa_icon', 255);
                if ($icon !== '') {
                    $info = str_starts_with($icon, 'uploads/') && !str_contains($icon, '..') ? @getimagesize(APP_ROOT . '/' . $icon) : false;
                    if (!$info || $info['mime'] !== 'image/png' || $info[0] < 192 || $info[0] !== $info[1]) {
                        flash('error', 'The app icon must be a square PNG of at least 192×192 (512×512 recommended) from your media library.');
                        redirect('admin/ux?tab=app');
                    }
                }
                $color = static fn(string $k, string $d) => preg_match('/^#[0-9a-fA-F]{6}$/', post($k)) ? post($k) : $d;
                Settings::set(['pwa_on' => $b('pwa_on'), 'pwa_was_on' => post('pwa_on') ? '1' : (setting('pwa_on') === '1' ? '1' : (string) setting('pwa_was_on', '0')), 'pwa_name' => $t('pwa_name', 60), 'pwa_short' => $t('pwa_short', 12),
                    'pwa_color' => $color('pwa_color', '#0a0e17'), 'pwa_bg' => $color('pwa_bg', '#0a0e17'), 'pwa_icon' => $icon, 'pwa_version' => (string) ((int) setting('pwa_version', '1') + 1)]);
                break;
            case 'maint':
                Settings::set(['maint_on' => $b('maint_on'), 'maint_title' => $t('maint_title', 120) ?: 'We will be back soon', 'maint_text' => $t('maint_text', 800), 'maint_ips' => preg_replace('/[^0-9a-fA-F:., ]/', '', $t('maint_ips', 300))]);
                break;
            case 'p404':
                Settings::set(['p404_title' => $t('p404_title', 120), 'p404_text' => $t('p404_text', 300), 'p404_links' => $t('p404_links', 1500)]);
                break;
        }
        Audit::log('ux.' . $tab);
        flash('success', 'Saved.');
        redirect('admin/ux?tab=' . $tab);
    }
}
