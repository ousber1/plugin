<?php
/** Generic marketing e-mail. Vars: $subject, $paragraphs (list of plain text), $code (optional), $items (optional list of [title, price]), $buttonUrl, $buttonLabel, $footnote */
$this->layout('emails/layout', ['subject' => $subject]);
?>
<?php foreach ($paragraphs ?? [] as $para): ?><p><?= e((string) $para) ?></p><?php endforeach; ?>
<?php if (!empty($items)): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0;border-top:1px solid #E6E1D7">
        <?php foreach ($items as [$title, $price]): ?>
            <tr><td style="padding:8px 0;border-bottom:1px solid #E6E1D7"><?= e((string) $title) ?></td><td style="padding:8px 0;border-bottom:1px solid #E6E1D7;text-align:<?= is_rtl() ? 'left' : 'right' ?>;white-space:nowrap"><?= e((string) $price) ?></td></tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>
<?php if (!empty($code)): ?>
    <p style="text-align:center;margin:24px 0"><span style="display:inline-block;border:2px dashed #C6A66B;padding:14px 26px;font-size:22px;letter-spacing:3px;font-family:Georgia,serif;color:#171717"><?= e((string) $code) ?></span></p>
<?php endif; ?>
<?php if (!empty($buttonUrl)): ?>
    <p style="text-align:center;margin:24px 0"><a href="<?= e((string) $buttonUrl) ?>" style="background:#171717;color:#FFFFFF;padding:14px 28px;text-decoration:none;letter-spacing:2px;font-size:13px;display:inline-block"><?= e((string) $buttonLabel) ?></a></p>
<?php endif; ?>
<?php if (!empty($footnote)): ?><p style="font-size:12px;color:#6F6A62"><?= e((string) $footnote) ?></p><?php endif; ?>
