<?php

namespace Paymenter\Extensions\Servers\PterodactylSSO\Admin\Clusters;

use Filament\Clusters\Cluster;

class Pterodactyl extends Cluster
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected static ?string $navigationLabel = 'Pterodactyl';

    protected static ?string $slug = 'pterodactyl';

    protected static string|\UnitEnum|null $navigationGroup = 'Extensions';

    protected static ?int $navigationSort = 32;
}
