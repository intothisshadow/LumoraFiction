<?php

/**
 * The cover cropper shown under a file field, shared by the story form and the picture library.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

use LumoraFiction\Helpers\Html;

/** @var string $cropInput the id of the file field the cropper reads */

// Shown by the script once a picture is chosen; without a script the whole picture is used.
?>
<div class="lf-cropper" data-lf-cropper data-lf-input="<?= Html::e($cropInput) ?>" data-lf-ratio="1.5" hidden>
    <p class="lf-hint" id="cover_crop_hint">Keep the whole picture, or choose a shape and drag the frame over the picture, or use the sliders, to pick the part to keep. The story page shows the cover in the shape you keep; story lists show it in a tall slot, whole when it is not tall.</p>
    <div class="lf-field">
        <label for="cover_crop_shape">Shape</label>
        <select id="cover_crop_shape" data-lf-crop-shape>
            <option value="whole" selected>Whole picture</option>
            <option value="landscape">Landscape (3 by 2)</option>
            <option value="portrait">Portrait (2 by 3)</option>
            <option value="square">Square</option>
            <option value="free">Free</option>
        </select>
    </div>
    <canvas class="lf-cropper__canvas" width="480" height="320" role="img" aria-label="Preview of the picture with the frame"></canvas>
    <div class="lf-cropper__controls">
        <div class="lf-field" data-lf-crop-free hidden><label for="cover_crop_width">Frame width</label><input type="range" id="cover_crop_width" min="10" max="100" value="100" step="1" data-lf-crop-fw></div>
        <div class="lf-field" data-lf-crop-free hidden><label for="cover_crop_height">Frame height</label><input type="range" id="cover_crop_height" min="10" max="100" value="100" step="1" data-lf-crop-fh></div>
        <div class="lf-choice">
            <input type="checkbox" id="cover_crop_use" data-lf-crop-use>
            <label for="cover_crop_use">Crop the picture to this frame</label>
        </div>
        <div class="lf-field"><label for="cover_crop_zoom">Zoom</label><input type="range" id="cover_crop_zoom" min="100" max="400" value="100" step="1" data-lf-crop-zoom></div>
        <div class="lf-field"><label for="cover_crop_left">Left to right</label><input type="range" id="cover_crop_left" min="0" max="100" value="50" step="1" data-lf-crop-x></div>
        <div class="lf-field"><label for="cover_crop_top">Top to bottom</label><input type="range" id="cover_crop_top" min="0" max="100" value="50" step="1" data-lf-crop-y></div>
    </div>
    <input type="hidden" name="crop_x" value="">
    <input type="hidden" name="crop_y" value="">
    <input type="hidden" name="crop_w" value="">
    <input type="hidden" name="crop_h" value="">
</div>
