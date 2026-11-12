<?php

if (! function_exists('icon')) {
    /** Ikona Material Symbols (písmo z Google Fonts); název podle https://fonts.google.com/icons. */
    function icon(string $name): string
    {
        return '<span class="material-symbols-outlined" aria-hidden="true">'.e($name).'</span>';
    }
}
