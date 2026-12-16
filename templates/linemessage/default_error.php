<?php
/**
 * Error card. Variables: $title (string), $message (string)
 *
 * @var \Cake\View\View $this
 */
$builder = $this->Line->builder();

$builder->addBubble()
    ->addHeader([$builder->text((string)($title ?? 'Error'), 'lg', null, 'bold')])
    ->addBodyText((string)($message ?? ''))
    ->applyColorScheme('error');

echo $builder->toJson();
