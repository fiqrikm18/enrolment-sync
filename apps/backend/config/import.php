<?php

declare(strict_types=1);

return [
    'max_file_size' => (int) ($_ENV['IMPORT_MAX_FILE_SIZE'] ?? 134_217_728),
    'batch_size' => max(1, min(2000, (int) ($_ENV['IMPORT_BATCH_SIZE'] ?? 500))),
];
