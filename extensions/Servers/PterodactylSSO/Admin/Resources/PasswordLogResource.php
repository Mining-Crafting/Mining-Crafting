<?php

namespace Paymenter\Extensions\Servers\PterodactylSSO\Admin\Resources;

use App\Models\DebugLog;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\PterodactylSSO\Admin\Clusters\Pterodactyl;
use Paymenter\Extensions\Servers\PterodactylSSO\Admin\Resources\PasswordLogResource\Pages;

class PasswordLogResource extends Resource
{
    protected static ?string $model = DebugLog::class;

    protected static ?string $cluster = Pterodactyl::class;

    protected static ?string $navigationLabel = 'Password Logs';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?string $slug = 'password-logs';

    protected static ?string $modelLabel = 'Password Log';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', 'pterodactyl_sso_password');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('context.event')
                    ->label('Event')
                    ->badge()
                    ->color('primary')
                    ->state(fn (DebugLog $record) => $record->context['event'] ?? 'password_rotated'),
                TextColumn::make('context.server_identifier')
                    ->label('Server Identifier')
                    ->copyable()
                    ->limit(24)
                    ->state(fn (DebugLog $record) => $record->context['server_identifier'] ?? '—'),
                TextColumn::make('context.user.email')
                    ->label('Client Email')
                    ->state(fn (DebugLog $record) => $record->context['user']['email'] ?? '—')
                    ->tooltip(fn (DebugLog $record) => $record->context['user']['email'] ?? null),
                TextColumn::make('context.triggered_by.email')
                    ->label('Initiated By')
                    ->state(fn (DebugLog $record) => $record->context['triggered_by']['email'] ?? '—')
                    ->tooltip(fn (DebugLog $record) => $record->context['triggered_by']['email'] ?? null),
                TextColumn::make('created_at')
                    ->label('Logged')
                    ->since()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
            ])
            ->paginationPageOptions([25, 50, 100]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ViewEntry::make('context')
                ->label('Log Details')
                ->view('admin.infolists.components.json')
                ->state(fn (DebugLog $record) => $record->context)
                ->columnSpanFull(),
        ]);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPasswordLogs::route('/'),
        ];
    }
}
