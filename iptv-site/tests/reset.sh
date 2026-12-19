#!/bin/sh
# Test helper: wipe customer data from the local test database and mock state.
cd "$(dirname "$0")/.." || exit 1
mysql -uroot iptvsite -e "DELETE FROM users WHERE role='customer'; DELETE FROM orders; DELETE FROM subscriptions; DELETE FROM jobs; DELETE FROM payment_events; DELETE FROM notifications; DELETE FROM rate_limits; DELETE FROM audit; DELETE FROM messages; DELETE FROM posts WHERE slug<>'how-to-set-up-your-subscription';"
rm -f /tmp/iptv-mock.json storage/logs/*.log
