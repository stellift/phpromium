<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class ShorthandNames
{
    /** @var array<string,non-empty-list<string>> */
    public const LONGHANDS = [
        'margin' => ['margin-top', 'margin-right', 'margin-bottom', 'margin-left'],
        'margin-inline' => ['margin-left', 'margin-right'],
        'margin-block' => ['margin-top', 'margin-bottom'],
        'padding' => ['padding-top', 'padding-right', 'padding-bottom', 'padding-left'],
        'padding-inline' => ['padding-left', 'padding-right'],
        'padding-block' => ['padding-top', 'padding-bottom'],
        'inset' => ['top', 'right', 'bottom', 'left'],
        'inset-inline' => ['left', 'right'],
        'inset-block' => ['top', 'bottom'],
        'border' => [
            'border-top-width', 'border-top-style', 'border-top-color', 'border-right-width', 'border-right-style', 'border-right-color',
            'border-bottom-width', 'border-bottom-style', 'border-bottom-color', 'border-left-width', 'border-left-style', 'border-left-color',
        ],
        'border-inline' => ['border-left-width', 'border-left-style', 'border-left-color', 'border-right-width', 'border-right-style', 'border-right-color'],
        'border-block' => ['border-top-width', 'border-top-style', 'border-top-color', 'border-bottom-width', 'border-bottom-style', 'border-bottom-color'],
        'border-top' => ['border-top-width', 'border-top-style', 'border-top-color'],
        'border-right' => ['border-right-width', 'border-right-style', 'border-right-color'],
        'border-bottom' => ['border-bottom-width', 'border-bottom-style', 'border-bottom-color'],
        'border-left' => ['border-left-width', 'border-left-style', 'border-left-color'],
        'border-width' => ['border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width'],
        'border-style' => ['border-top-style', 'border-right-style', 'border-bottom-style', 'border-left-style'],
        'border-color' => ['border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color'],
        'border-inline-width' => ['border-left-width', 'border-right-width'],
        'border-inline-style' => ['border-left-style', 'border-right-style'],
        'border-inline-color' => ['border-left-color', 'border-right-color'],
        'border-block-width' => ['border-top-width', 'border-bottom-width'],
        'border-block-style' => ['border-top-style', 'border-bottom-style'],
        'border-block-color' => ['border-top-color', 'border-bottom-color'],
        'border-radius' => ['border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius'],
        'outline' => ['outline-width', 'outline-style', 'outline-color'],
        'background' => [
            'background-image', 'background-position', 'background-size', 'background-repeat', 'background-origin', 'background-clip',
            'background-attachment', 'background-color',
        ],
        'mask' => ['mask-image', 'mask-position', 'mask-size', 'mask-repeat', 'mask-origin', 'mask-clip', 'mask-mode', 'mask-composite'],
        'font' => ['font-size', 'line-height', 'font-family', 'font-families', 'font-weight', 'font-style'],
        'font-family' => ['font-family', 'font-families'],
        'list-style' => ['list-style-type', 'list-style-position', 'list-style-image'],
        'text-decoration' => ['text-decoration', 'text-decoration-color', 'text-decoration-style', 'text-decoration-thickness'],
        'flex' => ['flex-grow', 'flex-shrink', 'flex-basis'],
        'flex-flow' => ['flex-direction', 'flex-wrap'],
        'gap' => ['row-gap', 'column-gap'],
        'columns' => ['column-count', 'column-width'],
        'column-rule' => ['column-rule-width', 'column-rule-style', 'column-rule-color'],
        'container' => ['container-name', 'container-type'],
        'overflow' => ['overflow-x', 'overflow-y'],
        'place-items' => ['align-items', 'justify-items'],
        'place-content' => ['align-content', 'justify-content'],
        'place-self' => ['align-self', 'justify-self'],
        'grid' => ['grid-template-rows', 'grid-template-columns', 'grid-template-areas', 'grid-auto-flow', 'grid-auto-rows', 'grid-auto-columns'],
        'grid-template' => ['grid-template-rows', 'grid-template-columns', 'grid-template-areas'],
        'grid-area' => ['grid-row-start', 'grid-column-start', 'grid-row-end', 'grid-column-end'],
        'grid-column' => ['grid-column-start', 'grid-column-end'],
        'grid-row' => ['grid-row-start', 'grid-row-end'],
        'animation' => [
            'animation-name', 'animation-duration', 'animation-delay', 'animation-timing-function', 'animation-iteration-count',
            'animation-direction', 'animation-fill-mode', 'animation-play-state',
        ],
    ];
}
