<?php

function escapeProductOptionValue(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function parseSubmittedProductOptions($submittedGroups, array &$errors): array
{
    if (!is_array($submittedGroups)) {
        return [];
    }

    $groups = [];
    $groupNames = [];

    foreach ($submittedGroups as $submittedGroup) {
        if (!is_array($submittedGroup)) {
            $errors[] = 'Please check the product options.';
            continue;
        }

        $name = trim((string) ($submittedGroup['group_name'] ?? ''));
        $selectionType = (string) ($submittedGroup['selection_type'] ?? 'single');
        $required = (string) ($submittedGroup['is_required'] ?? '0') === '1';
        $valuesText = (string) ($submittedGroup['values'] ?? '');

        if ($name === '' && trim($valuesText) === '') {
            continue;
        }

        if ($name === '' || strlen($name) > 80) {
            $errors[] = 'Each product option group must have a name of 80 characters or fewer.';
            continue;
        }

        if (!in_array($selectionType, ['single', 'multiple'], true)) {
            $errors[] = 'Please select a valid product option selection type.';
            continue;
        }

        if (in_array(strtolower($name), $groupNames, true)) {
            $errors[] = 'Product option group names must be unique for each product.';
            continue;
        }
        $groupNames[] = strtolower($name);

        $values = [];
        $valueNames = [];
        foreach (preg_split('/\r\n|\r|\n/', $valuesText) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = explode('|', $line, 2);
            $valueName = trim($parts[0]);
            $priceAdjustment = isset($parts[1]) ? trim($parts[1]) : '0';

            if ($valueName === '' || strlen($valueName) > 100) {
                $errors[] = 'Each product option choice must have a name of 100 characters or fewer.';
                continue;
            }

            if ($priceAdjustment === '' || !is_numeric($priceAdjustment)
                || (float) $priceAdjustment < 0
                || (float) $priceAdjustment > 99999999.99
            ) {
                $errors[] = 'Option price adjustments must be valid non-negative amounts.';
                continue;
            }

            if (in_array(strtolower($valueName), $valueNames, true)) {
                $errors[] = 'Option choices must be unique within each group.';
                continue;
            }
            $valueNames[] = strtolower($valueName);

            $values[] = [
                'name' => $valueName,
                'price_adjustment' => number_format((float) $priceAdjustment, 2, '.', '')
            ];
        }

        if (empty($values)) {
            $errors[] = 'Each product option group must have at least one valid choice.';
            continue;
        }

        $groups[] = [
            'name' => $name,
            'selection_type' => $selectionType,
            'is_required' => $required,
            'values' => $values
        ];
    }

    return $groups;
}

function saveProductOptionGroups(PDO $pdo, int $productId, array $groups): void
{
    $deleteStatement = $pdo->prepare(
        'DELETE FROM product_option_groups WHERE product_id = ?'
    );
    $deleteStatement->execute([$productId]);

    $groupStatement = $pdo->prepare(
        'INSERT INTO product_option_groups
            (product_id, group_name, selection_type, is_required, sort_order)
         VALUES (?, ?, ?, ?, ?)'
    );
    $valueStatement = $pdo->prepare(
        'INSERT INTO product_option_values
            (product_option_group_id, option_value, price_adjustment, sort_order)
         VALUES (?, ?, ?, ?)'
    );

    foreach ($groups as $groupIndex => $group) {
        $groupStatement->execute([
            $productId,
            $group['name'],
            $group['selection_type'],
            $group['is_required'] ? 1 : 0,
            $groupIndex
        ]);
        $groupId = (int) $pdo->lastInsertId();

        foreach ($group['values'] as $valueIndex => $value) {
            $valueStatement->execute([
                $groupId,
                $value['name'],
                $value['price_adjustment'],
                $valueIndex
            ]);
        }
    }
}

function loadProductOptionGroups(PDO $pdo, int $productId): array
{
    $groupStatement = $pdo->prepare(
        'SELECT product_option_group_id, group_name, selection_type, is_required
         FROM product_option_groups
         WHERE product_id = ?
         ORDER BY sort_order, product_option_group_id'
    );
    $groupStatement->execute([$productId]);
    $groups = $groupStatement->fetchAll();

    if (empty($groups)) {
        return [];
    }

    $valueStatement = $pdo->prepare(
        'SELECT product_option_value_id, option_value, price_adjustment
         FROM product_option_values
         WHERE product_option_group_id = ?
         ORDER BY sort_order, product_option_value_id'
    );

    foreach ($groups as &$group) {
        $valueStatement->execute([(int) $group['product_option_group_id']]);
        $group['values'] = $valueStatement->fetchAll();
        $group['valid_value_ids'] = [];
        foreach ($group['values'] as $value) {
            $group['valid_value_ids'][(int) $value['product_option_value_id']] = true;
        }
    }
    unset($group);

    return $groups;
}

function renderProductOptionsEditor(array $groups): string
{
    if (empty($groups)) {
        $groups = [[
            'group_name' => '',
            'selection_type' => 'single',
            'is_required' => true,
            'values_text' => ''
        ]];
    }

    $html = '<section class="mb-4" aria-labelledby="product-options-title">';
    $html .= '<div class="d-flex justify-content-between align-items-center gap-2 mb-2">';
    $html .= '<div><label id="product-options-title" class="form-label fw-bold mb-1">Product Options</label>';
    $html .= '<div class="small text-secondary">Add one option choice per line. Optional extra price format: Large|2.00</div></div>';
    $html .= '<button type="button" class="btn btn-fish-secondary btn-sm" id="add-option-group">Add Option Group</button></div>';
    $html .= '<div id="product-option-groups">';

    foreach ($groups as $index => $group) {
        $name = (string) ($group['group_name'] ?? $group['name'] ?? '');
        $selectionType = (string) ($group['selection_type'] ?? 'single');
        $isRequired = (bool) ($group['is_required'] ?? false);

        if (isset($group['values_text'])) {
            $valuesText = (string) $group['values_text'];
        } elseif (isset($group['values']) && is_string($group['values'])) {
            $valuesText = $group['values'];
        } else {
            $lines = [];
            foreach (($group['values'] ?? []) as $value) {
                $lines[] = (string) $value['option_value']
                    . '|'
                    . number_format((float) ($value['price_adjustment'] ?? 0), 2, '.', '');
            }
            $valuesText = implode("\n", $lines);
        }

        $html .= renderProductOptionsGroupRow((int) $index, $name, $selectionType, $isRequired, $valuesText);
    }

    $html .= '</div></section>';
    $html .= '<template id="product-option-group-template">';
    $html .= renderProductOptionsGroupRow('__INDEX__', '', 'single', true, '');
    $html .= '</template>';
    $html .= '<script>
        (function () {
            const container = document.getElementById("product-option-groups");
            const template = document.getElementById("product-option-group-template");
            const addButton = document.getElementById("add-option-group");
            if (!container || !template || !addButton) return;
            let nextIndex = 0;
            container.querySelectorAll("[name]").forEach(function (field) {
                const match = field.name.match(/product_options\\[(\\d+)\\]/);
                if (match) nextIndex = Math.max(nextIndex, Number(match[1]) + 1);
            });
            addButton.addEventListener("click", function () {
                container.insertAdjacentHTML("beforeend", template.innerHTML.replace(/__INDEX__/g, String(nextIndex)));
                nextIndex += 1;
            });
            container.addEventListener("click", function (event) {
                const button = event.target.closest("[data-remove-option-group]");
                if (button) button.closest(".product-option-group").remove();
            });
        }());
    </script>';

    return $html;
}

function renderProductOptionsGroupRow($index, string $name, string $selectionType, bool $isRequired, string $valuesText): string
{
    $safeName = escapeProductOptionValue($name);
    $safeValues = escapeProductOptionValue($valuesText);
    $singleSelected = $selectionType === 'single' ? ' selected' : '';
    $multipleSelected = $selectionType === 'multiple' ? ' selected' : '';
    $requiredChecked = $isRequired ? ' checked' : '';
    $html = '<div class="product-option-group border rounded-3 p-3 mb-2">';
    $html .= '<div class="row g-2 align-items-end">';
    $html .= '<div class="col-md-4"><label class="form-label">Group Name</label>';
    $html .= '<input class="form-control" name="product_options[' . $index . '][group_name]" maxlength="80" value="' . $safeName . '" placeholder="Sugar Level"></div>';
    $html .= '<div class="col-md-3"><label class="form-label">Selection</label>';
    $html .= '<select class="form-select" name="product_options[' . $index . '][selection_type]">';
    $html .= '<option value="single"' . $singleSelected . '>Choose one</option>';
    $html .= '<option value="multiple"' . $multipleSelected . '>Choose multiple</option>';
    $html .= '</select></div>';
    $html .= '<div class="col-md-3"><label class="form-label">Required</label>';
    $html .= '<input type="hidden" name="product_options[' . $index . '][is_required]" value="0">';
    $html .= '<div class="form-check"><input class="form-check-input" type="checkbox" name="product_options[' . $index . '][is_required]" value="1"' . $requiredChecked . '>';
    $html .= '<label class="form-check-label">Customer must choose</label></div></div>';
    $html .= '<div class="col-md-2 text-md-end"><button type="button" class="btn btn-fish-secondary btn-sm" data-remove-option-group>Remove</button></div>';
    $html .= '<div class="col-12"><label class="form-label">Choices</label>';
    $html .= '<textarea class="form-control" name="product_options[' . $index . '][values]" rows="3" placeholder="Normal Sugar&#10;Less Sugar&#10;Half Sugar&#10;No Sugar">' . $safeValues . '</textarea>';
    $html .= '<div class="form-text">For an extra charge, add a pipe and amount, for example: Large|2.00</div></div>';
    $html .= '</div></div>';

    return $html;
}
