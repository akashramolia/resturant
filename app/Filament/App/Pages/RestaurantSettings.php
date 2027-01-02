<?php

declare(strict_types=1);

namespace App\Filament\App\Pages;

use App\Domain\TokenQueue;
use App\Enums\OrderType;
use App\Filament\App\Support\Staff;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Restaurant profile and bill settings (owner / manager).
 *
 * @property-read Schema $form
 */
class RestaurantSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Restaurant & bill';

    protected static ?string $title = 'Restaurant & bill settings';

    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.app.pages.restaurant-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Staff::canManage();
    }

    public function mount(): void
    {
        $this->form->fill(Staff::restaurant()->only([
            'name', 'legal_name', 'gstin', 'fssai', 'phone', 'email', 'address', 'city', 'state', 'pincode',
            'invoice_prefix', 'prices_include_gst', 'default_gst_rate', 'service_charge_percent', 'bill_footer',
            'self_order_enabled', 'kiosk_enabled', 'token_enabled',
        ]) + ['token_order_types' => TokenQueue::orderTypes(Staff::restaurant())]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Restaurant')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(150),
                TextInput::make('legal_name')->label('Legal / company name')->maxLength(150),
                TextInput::make('gstin')->label('GSTIN')->length(15)->regex('/^[0-9]{2}[A-Z0-9]{13}$/'),
                TextInput::make('fssai')->label('FSSAI licence no.')->maxLength(20),
                TextInput::make('phone')->tel()->maxLength(20),
                TextInput::make('email')->email()->maxLength(150),
                Textarea::make('address')->rows(2)->columnSpanFull(),
                TextInput::make('city')->maxLength(80),
                TextInput::make('state')->maxLength(80),
                TextInput::make('pincode')->maxLength(10),
            ]),
            Section::make('Bill')->columns(2)->schema([
                TextInput::make('invoice_prefix')->label('Bill number prefix')->required()->maxLength(10)->alphaNum()
                    ->helperText('Bills are numbered PREFIX/2627/0001, a new series each financial year.'),
                TextInput::make('default_gst_rate')->label('Default GST % for new items')->numeric()->minValue(0)->maxValue(28)->required(),
                TextInput::make('service_charge_percent')->label('Service charge %')->numeric()->minValue(0)->maxValue(20)->required()
                    ->helperText('0 = no service charge. Staff can switch it off on a bill.'),
                Toggle::make('prices_include_gst')->label('Menu prices include GST'),
                Textarea::make('bill_footer')->label('Bill footer')->rows(2)->maxLength(500)->columnSpanFull()->placeholder('Thank you! Visit again.'),
            ]),
            Section::make('QR and kiosk ordering')->columns(2)->visible(fn (): bool => Staff::feature('qr_ordering', 'kiosk'))->schema([
                Toggle::make('self_order_enabled')->label('Customers can order by scanning the table QR code')->visible(fn (): bool => Staff::feature('qr_ordering'))
                    ->helperText('Orders wait in Service → QR & kiosk orders until staff accept them. Print the codes from that page.'),
                Toggle::make('kiosk_enabled')->label('Self-service kiosk (takeaway, pay at the counter)')->visible(fn (): bool => Staff::feature('kiosk'))
                    ->helperText('Open the kiosk link from Service → QR & kiosk orders on a tablet at the counter.'),
            ]),
            Section::make('Token numbers and queue screen')->columns(2)->visible(fn (): bool => Staff::feature('token_queue'))->schema([
                Toggle::make('token_enabled')->label('Give orders a token number')
                    ->helperText('Tokens start from 1 every day and print on the bill and KOT. Show the customer screen from Service → Token queue.'),
                CheckboxList::make('token_order_types')->label('Orders that get a token')
                    ->options(OrderType::options())->required()->columns(3),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        // The token section is hidden when the admin has token numbers off: keep the saved order types then.
        if (array_key_exists('token_order_types', $data)) {
            $data['token_order_types'] = implode(',', array_values((array) $data['token_order_types']));
        }
        Staff::restaurant()->update($data);
        Notification::make()->success()->title('Settings saved')->send();
    }
}
