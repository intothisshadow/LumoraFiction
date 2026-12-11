<?php

/**
 * Import terms: the upload form and, after a file is read, what importing it would do.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.8.0
 */

declare(strict_types=1);

use LumoraFiction\Helpers\Html;

/** @var array{report: array{created: list<array{name: string, parent: string, aliases: list<string>}>, existing: list<array{name: string, note: string, aliases: list<string>}>, skipped: list<array{line: int, name: string, reason: string}>, aliases: int}, type: \LumoraFiction\Models\TermType, payload: string}|null $import */
/** @var array<string, string> $errors */
/** @var string $errorSummary trusted markup from the error-summary view */
/** @var \LumoraFiction\Services\ClassificationLabels $labels */
/** @var list<\LumoraFiction\Models\TermType> $types */
/** @var string $previewAction */
/** @var string $applyAction */
/** @var string $cancelUrl */
/** @var string $sampleUrl */
/** @var int $maxKilobytes */
/** @var int $maxRows */
/** @var string $csrfToken */
?>
<?= $errorSummary ?>

<?php if ($import !== null): ?>
    <?php
    $report = $import['report'];
    $changes = $report['created'] !== [] || $report['aliases'] > 0;
    ?>
    <section class="lf-card" aria-labelledby="lf-preview-heading">
        <h2 id="lf-preview-heading">What importing into <?= Html::e($labels->lowerPlural($import['type'])) ?> would do</h2>
        <p>New terms: <?= count($report['created']) ?>. New aliases: <?= (int) $report['aliases'] ?>. Already on the list: <?= count($report['existing']) ?>. Skipped: <?= count($report['skipped']) ?>. Nothing has been changed yet.</p>

        <?php if ($report['skipped'] !== []): ?>
            <h3>Skipped</h3>
            <table class="lf-table">
                <caption class="lf-visually-hidden">Entries that will be skipped</caption>
                <thead><tr><th scope="col">Row</th><th scope="col">Name</th><th scope="col">Why</th></tr></thead>
                <tbody>
                    <?php foreach ($report['skipped'] as $row): ?>
                        <tr><td><?= (int) $row['line'] ?></td><th scope="row"><?= Html::e($row['name'] === '' ? '(no name)' : $row['name']) ?></th><td><?= Html::e($row['reason']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($report['created'] !== []): ?>
            <h3>Will be created</h3>
            <table class="lf-table">
                <caption class="lf-visually-hidden">Terms that will be created</caption>
                <thead><tr><th scope="col">Name</th><th scope="col">Fandom</th><th scope="col">Aliases</th></tr></thead>
                <tbody>
                    <?php foreach ($report['created'] as $row): ?>
                        <tr><th scope="row"><?= Html::e($row['name']) ?></th><td><?= Html::e($row['parent']) ?></td><td><?= Html::e(implode(', ', $row['aliases'])) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($report['existing'] !== []): ?>
            <h3>Already on the list</h3>
            <table class="lf-table">
                <caption class="lf-visually-hidden">Names already on the list</caption>
                <thead><tr><th scope="col">Name</th><th scope="col">What happens</th><th scope="col">New aliases</th></tr></thead>
                <tbody>
                    <?php foreach ($report['existing'] as $row): ?>
                        <tr><th scope="row"><?= Html::e($row['name']) ?></th><td><?= Html::e($row['note']) ?></td><td><?= Html::e(implode(', ', $row['aliases'])) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($changes): ?>
            <form method="post" action="<?= Html::e($applyAction) ?>" class="lf-form">
                <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
                <input type="hidden" name="kind" value="<?= Html::e($import['type']->value) ?>">
                <input type="hidden" name="payload" value="<?= Html::e($import['payload']) ?>">
                <p>
                    <button type="submit" class="lf-button">Import these terms</button>
                    <a href="<?= Html::e($cancelUrl) ?>" class="lf-button lf-button--secondary">Cancel</a>
                </p>
            </form>
        <?php else: ?>
            <p>There is nothing to import. <a href="<?= Html::e($cancelUrl) ?>">Choose another file</a></p>
        <?php endif; ?>
    </section>
<?php else: ?>
    <p class="lf-lead">Add many fandoms, characters, tags and so on at once from a CSV or JSON file. Names already on a list are not added twice, and you see what would happen before anything is saved.</p>
    <p class="lf-hint">You are responsible for where your file comes from and whether you may reuse what is in it.</p>

    <section class="lf-card" aria-labelledby="lf-import-heading">
        <h2 id="lf-import-heading">Read a file</h2>
        <form method="post" action="<?= Html::e($previewAction) ?>" enctype="multipart/form-data" class="lf-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= Html::e($csrfToken) ?>">
            <div class="lf-field<?= isset($errors['kind']) ? ' lf-field--error' : '' ?>">
                <label for="kind">List the file holds</label>
                <select id="kind" name="kind">
                    <?php foreach ($types as $type): ?>
                        <option value="<?= Html::e($type->value) ?>"><?= Html::e($labels->plural($type)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="lf-field<?= isset($errors['terms_file']) ? ' lf-field--error' : '' ?>">
                <label for="terms_file">CSV or JSON file</label>
                <input type="file" id="terms_file" name="terms_file" accept=".csv,.json,text/csv,application/json" aria-describedby="terms_file_hint">
                <p class="lf-hint" id="terms_file_hint">UTF-8, up to <?= (int) $maxKilobytes ?> KB and <?= (int) $maxRows ?> terms. A CSV file starts with the column names name, description, aliases and parent; only name is needed. Separate several aliases with a | sign. The parent column names the fandom of a character or relationship, which must already be on the site.</p>
            </div>
            <p><button type="submit" class="lf-button">Preview the import</button></p>
        </form>
    </section>

    <section class="lf-card" aria-labelledby="lf-samples-heading">
        <h2 id="lf-samples-heading">Sample files</h2>
        <ul>
            <li><a href="<?= Html::e($sampleUrl . '/format') ?>">Format sample</a>: two example characters showing every column.</li>
            <li><a href="<?= Html::e($sampleUrl . '/tags') ?>">Starter tags</a>: about 150 common tags with short descriptions and aliases, to import into Tags. A starting point to prune, not a standard.</li>
        </ul>
    </section>
<?php endif; ?>
