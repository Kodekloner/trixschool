<?php
$type = $definition['question_type'];
$options = $definition['options'];
$correct = $definition['correct_answer'];
$items = array();
$label = 'Expected answer';

if (in_array($type, array('singlechoice', 'multichoice'), true)) {
    foreach ($options as $key => $option) { ?>
        <div class="quesanslist<?php echo in_array($key, (array) $correct, true) ? ' active' : ''; ?>">
            <?php echo html_escape($option); ?>
        </div>
    <?php }
} elseif ($type === 'true_false') {
    $items[] = ucfirst((string) $correct);
} elseif ($type === 'short_answer') {
    $label = 'Accepted answers';
    $items = (array) $correct;
} elseif ($type === 'numeric') {
    $items[] = $correct['value'] . ' (tolerance ' . $correct['tolerance'] . ')';
} elseif ($type === 'matching') {
    $right_labels = array_column($options['matching_right'], 'label', 'id');
    foreach ($options['matching_left'] as $left) {
        $items[] = $left['label'] . ' → ' . $right_labels[$correct[$left['id']]];
    }
} elseif ($type === 'ordering') {
    $labels = array_column($options['dynamic'], 'option', 'id');
    foreach ($correct as $index => $id) {
        $items[] = ($index + 1) . '. ' . $labels[$id];
    }
} elseif ($type === 'long_answer') {
    $mode = question_definition_marking_mode($definition['response_schema']); ?>
    <p><strong>Marking mode</strong> <?php echo html_escape(ucfirst($mode)); ?></p>
    <?php if ($mode === 'automatic') {
        $label = 'Accepted answers';
        $items = (array) $correct;
    } elseif (!empty($definition['marking_scheme'])) {
        $label = 'Marking scheme / rubric';
        $items[] = $definition['marking_scheme'];
    }
}
if ($items) { ?>
    <p><strong><?php echo html_escape($label); ?></strong></p>
    <ul>
        <?php foreach ($items as $item) { ?><li><?php echo nl2br(html_escape($item)); ?></li><?php } ?>
    </ul>
<?php } ?>
