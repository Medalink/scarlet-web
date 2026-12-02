<?php

return [

    'fixes' => json_decode((string) file_get_contents(__DIR__.'/addon_errors.json'), true, flags: JSON_THROW_ON_ERROR)['fixes'],

];
