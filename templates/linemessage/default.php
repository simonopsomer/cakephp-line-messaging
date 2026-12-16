<?php
/**
 * Generic notification card.
 *
 * Variables: $title (string), $message (string), $scheme (info|success|warning|error|attention|basic, default info)
 *
 * @var \Cake\View\View $this
 */
$builder = $this->Line->builder();

$builder->addBubble()
    ->addHeader([$builder->text((string)($title ?? ''), 'lg', null, 'bold')])
    ->addBodyText((string)($message ?? ''))
    ->applyColorScheme($scheme ?? 'info');

echo $builder->toJson();
