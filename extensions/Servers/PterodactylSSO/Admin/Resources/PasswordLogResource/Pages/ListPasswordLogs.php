<?php

namespace Paymenter\Extensions\Servers\PterodactylSSO\Admin\Resources\PasswordLogResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Paymenter\Extensions\Servers\PterodactylSSO\Admin\Resources\PasswordLogResource;

class ListPasswordLogs extends ListRecords
{
    protected static string $resource = PasswordLogResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}

