<?php
const LABEL_COLORS = ['plum' => 'Plum', 'blue' => 'Blue', 'green' => 'Green', 'amber' => 'Amber', 'rose' => 'Rose', 'gray' => 'Gray'];

function labelChip(array $label): void
{
    $color = isset(LABEL_COLORS[$label['color']]) ? $label['color'] : 'gray';
    ?>
    <span class="label-chip label-<?= escape($color) ?>"><?= escape($label['name']) ?></span>
    <?php
}

function labelFields(string $name = '', string $color = 'plum'): void
{
    ?>
    <label>Label name<input name="name" required maxlength="32" value="<?= escape($name) ?>"></label>
    <label>Color
        <select name="color">
            <?php foreach (LABEL_COLORS as $value => $label): ?>
                <option value="<?= escape($value) ?>" <?= $value === $color ? 'selected' : '' ?>><?= escape($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <?php
}
