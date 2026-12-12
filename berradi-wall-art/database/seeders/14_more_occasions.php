<?php

/*
 * v3.5 more occasions for the "Occasions" menu (FR + AR): Noël, baptême, grandparents' days, long-distance
 * relationship. Only creates missing slugs; the owner can rename, reorder or hide them.
 */

use App\Core\Database;

return static function (Database $db): void {
    $list = [
        ['noel', 'Noël', 'رأس السنة', 'tree', '2026-12-25', 1, 21],
        ['bapteme', 'Baptême', 'العقيقة', 'stars', null, 0, 0],
        ['fete-des-grands-meres', 'Fête des grands-mères', 'عيد الجدات', 'flower1', null, 0, 0],
        ['fete-des-grands-peres', 'Fête des grands-pères', 'عيد الأجداد', 'cup-hot', null, 0, 0],
        ['relation-a-distance', 'Relation à distance', 'علاقة عن بعد', 'globe2', null, 0, 0],
    ];
    $base = 1000; // placed by the order below
    foreach ($list as $i => [$slug, $fr, $ar, $icon, $date, $yearly, $days]) {
        $id = $db->value("SELECT id FROM product_tags WHERE tag_type = 'occasion' AND slug = ?", [$slug]);
        if ($id === null) {
            $row = ['tag_type' => 'occasion', 'slug' => $slug, 'name' => $fr, 'icon' => $icon, 'sort_order' => $base + ($i + 1) * 10];
            $id = $db->insert('product_tags', $row);
            if ($date !== null) {
                // v2.3 columns (yearly date + countdown); ignored if this runs before that update
                try {
                    $db->query('UPDATE product_tags SET event_date = ?, yearly = ?, countdown_days = ? WHERE id = ?', [$date, $yearly, $days, (int) $id]);
                } catch (\Throwable) {
                }
            }
        }
        $db->query("INSERT IGNORE INTO translations (entity_type, entity_id, locale, field, value) VALUES ('product_tag', ?, 'ar', 'name', ?)", [(int) $id, $ar]);
    }
    // menu order of the big gift shops (there is no reorder screen; occasions added by hand keep their place after)
    $order = ['noel', 'anniversaire', 'saint-valentin', 'mariage', 'naissance', 'bapteme', 'cremaillere', 'fete-des-meres', 'fete-des-peres',
        'fete-des-grands-meres', 'fete-des-grands-peres', 'relation-a-distance', 'aid', 'ramadan', 'diplome', 'entreprise', 'merci'];
    foreach ($order as $i => $slug) {
        $db->query("UPDATE product_tags SET sort_order = ? WHERE tag_type = 'occasion' AND slug = ?", [($i + 1) * 10, $slug]);
    }
};
