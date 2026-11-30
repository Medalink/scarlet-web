<?php

return [

    'fixes' => [
        [
            'kind' => 'e',
            'place' => 'XPBar.lua:527',
            'message' => 'XPBar.lua:527: attempt to call a nil value',
            'version' => '1.1.4',
            'commit' => '0d4b637',
        ],
        [
            'kind' => 'e',
            'place' => 'Capture.lua:845',
            'message' => "GetAuraDataByIndex(): Auras cannot be accessed when secret while tainted by 'Scarlet' Lua Taint: Scarlet",
            'version' => '1.1.5',
            'commit' => 'b69ed0f',
        ],
        [
            'kind' => 'e',
            'place' => 'Capture.lua:849',
            'message' => "GetAuraDataByIndex(): Auras cannot be accessed when secret while tainted by 'Scarlet' Lua Taint: Scarlet",
            'version' => '1.1.5',
            'commit' => 'b69ed0f',
        ],
    ],

];
