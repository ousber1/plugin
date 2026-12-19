#!/bin/sh
# Test helper: wipe customer data from the local test database and mock state.
cd "$(dirname "$0")/.." || exit 1
mysql -uroot iptvsite -e "DELETE FROM users WHERE role='customer'; DELETE FROM orders; DELETE FROM subscriptions; DELETE FROM jobs; DELETE FROM payment_events; DELETE FROM notifications; DELETE FROM rate_limits; DELETE FROM audit; DELETE FROM messages; DELETE FROM posts WHERE slug<>'how-to-set-up-your-subscription';"
rm -f /tmp/iptv-mock.json storage/logs/*.log
mysql -uroot iptvsite -e "DELETE FROM visits; DELETE FROM coupons; DELETE FROM page_revisions; DELETE FROM media; DELETE FROM pages WHERE is_home = 0; REPLACE INTO settings (k, v) VALUES ('manual_wallets', 'USDT (TRC20)|TTestWalletAddressForDemoOnly0001'); DELETE FROM settings WHERE k IN ('announce_on','announce_text','announce_url','nav_menu','logo_path','analytics_exclude_ips','chat_on','header_cta_text','custom_css','theme_font');" 2>/dev/null
php tests/cli.php 'App\DB::q("UPDATE pages SET sections = ?, draft = NULL, status = \"published\" WHERE is_home = 1", [json_encode(App\Builder::homeTemplate())]);' 2>/dev/null
rm -rf uploads/20*
mysql -uroot iptvsite -e "DELETE FROM gift_codes; DELETE FROM message_replies; DELETE FROM settings WHERE k IN ('portal_json','ticket_categories');" 2>/dev/null
