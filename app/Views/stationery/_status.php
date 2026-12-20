<?php
/** Badge de statut. @var string $s */
use App\Services\Stationery\StationeryCatalog;
?>
<span class="badge text-bg-<?= e(StationeryCatalog::statusBadge((string) $s)) ?>"><?= e(t('st.status.' . $s)) ?></span>
