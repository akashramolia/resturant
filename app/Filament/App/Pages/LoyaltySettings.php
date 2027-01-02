<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Filament\App\Support\Staff;
use App\Sms\SmsSender;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Loyalty points, feedback link and SMS status (owner / manager).
 *
 * @property-read Schema $form
 */
class LoyaltySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Loyalty & feedback';

    protected static ?string $title = 'Loyalty & feedback';

    protected static ?string $slug = 'loyalty-settings';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.app.pages.restaurant-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Staff::canManage() && Staff::feature('loyalty', 'feedback');
    }

    public function mount(): void
    {
        $this->form->fill(Staff::restaurant()->only([
            'loyalty_enabled', 'loyalty_points_per_100', 'loyalty_point_value', 'loyalty_min_redeem', 'feedback_enabled',
        ]));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Loyalty points')->columns(3)->visible(fn (): bool => Staff::feature('loyalty'))->schema([
                Toggle::make('loyalty_enabled')->label('Give loyalty points on bills')->live()->columnSpanFull()
                    ->helperText('Customers are found by mobile number on the bill. Points are used as a payment ("Loyalty points") on a later bill.'),
                TextInput::make('loyalty_points_per_100')->label('Points per ₹100 paid')->numeric()->minValue(0)->maxValue(100)->required(),
                TextInput::make('loyalty_point_value')->label('Value of 1 point (₹)')->numeric()->minValue(0.01)->maxValue(100)->required(),
                TextInput::make('loyalty_min_redeem')->label('Points needed before using')->integer()->minValue(0)->maxValue(100000)->required(),
                Placeholder::make('example')->label('Example')->columnSpanFull()
                    ->content(function (Get $get): string {
                        $per = (float) ($get('loyalty_points_per_100') ?: 0);
                        $val = (float) ($get('loyalty_point_value') ?: 0);
                        $pts = (int) floor(1000 * $per / 100);

                        return 'A ₹1,000 bill earns '.$pts.' points, worth ₹'.number_format($pts * $val, 2).' on a later bill ('.($per * $val).'% back).';
                    }),
            ]),
            Section::make('Feedback after the meal')->visible(fn (): bool => Staff::feature('feedback'))->schema([
                Toggle::make('feedback_enabled')->label('Print a feedback link on each bill')
                    ->helperText('Guests rate food, service and ambience. Answers show under Customers > Feedback.'),
            ]),
            Section::make('SMS')->visible(fn (): bool => Staff::feature('sms_offers'))->schema([
                Placeholder::make('sms')->label('SMS provider')
                    ->content(fn (): string => app(SmsSender::class)->isLive()
                        ? 'Connected ('.app(SmsSender::class)->name().').'
                        : 'Not connected yet. SMS offers are only written to the log until Aristo connects a provider.'),
            ]),
        ]);
    }

    public function save(): void
    {
        Staff::restaurant()->update($this->form->getState());
        Notification::make()->success()->title('Settings saved')->send();
    }
}
