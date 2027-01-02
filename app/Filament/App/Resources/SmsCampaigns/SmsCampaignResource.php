<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\SmsCampaigns;

use App\Domain\DomainException;
use App\Domain\SmsOffers;
use App\Filament\App\Support\Staff;
use App\Models\SmsCampaign;
use App\Sms\SmsSender;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SmsCampaignResource extends Resource
{
    protected static ?string $model = SmsCampaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?string $navigationLabel = 'SMS offers';

    protected static ?string $modelLabel = 'SMS offer';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Offer name (for you)')->required()->maxLength(120)->placeholder('e.g. Weekend 10% off'),
            TextInput::make('dlt_template_id')->label('DLT template ID')->maxLength(40)
                ->helperText('From your SMS provider. The message must match the approved template exactly.'),
            Select::make('audience')->options(SmsCampaign::AUDIENCES)->default('all')->required()->live(),
            TextInput::make('audience_days')->label('Days')->integer()->minValue(1)->maxValue(730)->default(30)->live(debounce: 500)
                ->visible(fn (Get $get): bool => in_array($get('audience'), ['recent', 'lapsed'], true)),
            Textarea::make('message')->required()->rows(4)->maxLength(SmsOffers::MAX_LENGTH)->columnSpanFull()->live(debounce: 500)
                ->placeholder('Hi {name}, enjoy 10% off at {restaurant} this weekend. Show this SMS at billing.')
                ->helperText(fn (?string $state): string => mb_strlen((string) $state).' characters, '.max(1, (int) ceil(mb_strlen((string) $state) / 153)).' SMS part(s) each. {name} and {restaurant} are filled in for each customer.'),
            Placeholder::make('reach')->label('Will reach')->columnSpanFull()
                ->content(fn (Get $get): string => app(SmsOffers::class)->count((string) ($get('audience') ?: 'all'), (int) ($get('audience_days') ?: 30)).' customers who agreed to SMS offers'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->poll('15s')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('audience')->formatStateUsing(fn (string $state, SmsCampaign $record): string => match ($state) {
                    'recent' => 'Visited in '.$record->audience_days.' days',
                    'lapsed' => 'Away '.$record->audience_days.'+ days',
                    'top' => 'Top 100',
                    default => 'All',
                }),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'sent' => 'success', 'sending' => 'warning', 'failed' => 'danger', default => 'gray'
                }),
                TextColumn::make('recipients'),
                TextColumn::make('sent')->label('Done'),
                TextColumn::make('failed'),
                TextColumn::make('driver')->label('Sent via')->formatStateUsing(fn (?string $state): string => $state === 'log' ? 'Log only (not sent)' : (string) $state)->placeholder('-'),
                TextColumn::make('sent_at')->label('Finished')->dateTime('d-m-Y h:i A')->placeholder('-'),
            ])
            ->recordActions([
                Action::make('send')->label('Send')->icon(Heroicon::OutlinedPaperAirplane)->color('success')
                    ->visible(fn (SmsCampaign $record): bool => $record->status === SmsCampaign::DRAFT)
                    ->requiresConfirmation()
                    ->modalHeading('Send this offer?')
                    ->modalDescription(fn (SmsCampaign $record): string => 'It goes to '.app(SmsOffers::class)->count($record->audience, $record->audience_days).' customers. '
                        .(app(SmsSender::class)->isLive() ? 'Your SMS provider may charge for each message.' : 'No SMS provider is connected yet, so messages are only written to the log and nobody receives them.'))
                    ->action(function (SmsCampaign $record): void {
                        try {
                            $c = app(SmsOffers::class)->send($record);
                            Notification::make()->success()->title('Sending to '.$c->recipients.' customers')->send();
                        } catch (DomainException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
                EditAction::make()->visible(fn (SmsCampaign $record): bool => $record->status === SmsCampaign::DRAFT),
                DeleteAction::make()->visible(fn (SmsCampaign $record): bool => $record->status === SmsCampaign::DRAFT),
            ]);
    }

    public static function canViewAny(): bool
    {
        return Staff::canManage() && Staff::feature('sms_offers');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSmsCampaigns::route('/')];
    }
}
