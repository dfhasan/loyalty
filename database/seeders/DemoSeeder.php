<?php

namespace Database\Seeders;

use App\Enums\BusinessRole;
use App\Enums\RewardStatus;
use App\Enums\TransactionType;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramItem;
use App\Models\User;
use App\Services\Cards\CardIssuer;
use App\Support\Branding\ThemePresets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Two demo businesses with 60 days of believable history, so every screen has something to show.
 * The ledger is written in bulk but with the same arithmetic as StampService / RewardIssuer /
 * RedemptionService: stamps roll over into rewards, rewards are redeemed on later visits.
 * Deterministic (fixed seed). All demo accounts use the password "password".
 */
class DemoSeeder extends Seeder
{
    private const DAYS = 60;

    private const CUSTOMERS = 40;

    /** @var list<array{email: string, role: string}> */
    public array $accounts = [];

    public function run(CardIssuer $issuer): void
    {
        mt_srand(20261204);

        DB::transaction(function () use ($issuer) {
            $admin = $this->user('Platform Admin', 'admin@loyalty.test', 'en');
            $admin->forceFill(['is_platform_admin' => true])->save();
            $this->accounts[] = ['email' => 'admin@loyalty.test', 'role' => 'platform admin'];

            foreach ($this->businesses() as $spec) {
                $this->seedBusiness($spec, $issuer);
            }
        });

        if ($this->command) {
            $this->command->info('Demo accounts (password: password)');
            $this->command->table(['Email', 'Role'], $this->accounts);
        }
    }

    private function businesses(): array
    {
        return [
            [
                'name' => 'Lumière Salon', 'slug' => 'lumiere', 'domain' => 'lumiere.test', 'preset' => 'rose', 'icon' => 'scissors',
                'locale' => 'ar', 'timezone' => 'Asia/Kuwait', 'contact' => '+965 2200 1100',
                'team' => [['Noura Al-Sabah', 'owner'], ['Huda Al-Mutairi', 'manager'], ['Rania Haddad', 'staff']],
                'first' => ['نورة', 'سارة', 'مريم', 'فاطمة', 'دانة', 'لولوة', 'هيا', 'شيخة', 'ريم', 'جود', 'لينا', 'منيرة', 'عائشة'],
                'last' => ['العتيبي', 'الكندري', 'الشمري', 'العنزي', 'الرشيدي', 'المطيري', 'العجمي', 'الدوسري', 'الهاجري'],
                'hours' => [10, 21], 'peaks' => [4 => 1.6, 6 => 1.5, 5 => 0.4], // Thu & Sat busy, Fri quiet (Carbon dayOfWeek)
                'programs' => [
                    [
                        'name' => ['en' => 'Blow-dry Card', 'ar' => 'بطاقة الاستشوار'],
                        'description' => ['en' => 'Every blow-dry, haircut or manicure earns a stamp.', 'ar' => 'كل استشوار أو قص أو مانيكير يمنحك ختمًا.'],
                        'reward_title' => ['en' => 'Free blow-dry', 'ar' => 'استشوار مجاني'],
                        'reward_description' => ['en' => 'One complimentary blow-dry with any stylist.', 'ar' => 'استشوار مجاني واحد مع أي مصففة.'],
                        'terms' => ['en' => 'One stamp per visit. Rewards are valid for 90 days.', 'ar' => 'ختم واحد لكل زيارة. المكافآت صالحة لمدة 90 يومًا.'],
                        'stamps' => 6, 'cooldown' => 60, 'per_day' => 1,
                        'items' => [['Blow-dry', 'استشوار'], ['Haircut', 'قص شعر'], ['Manicure', 'مانيكير']],
                    ],
                    [
                        'name' => ['en' => 'Colour Club', 'ar' => 'نادي الصبغة'],
                        'description' => ['en' => 'For colour regulars.', 'ar' => 'لعميلات الصبغة الدائمات.'],
                        'reward_title' => ['en' => '50% off your next colour', 'ar' => 'خصم 50% على الصبغة القادمة'],
                        'reward_description' => ['en' => 'Half price on a full colour or root touch-up.', 'ar' => 'نصف السعر على صبغة كاملة أو صبغة جذور.'],
                        'terms' => ['en' => 'Rewards are valid for 90 days.', 'ar' => 'المكافآت صالحة لمدة 90 يومًا.'],
                        'stamps' => 4, 'cooldown' => 1440, 'per_day' => 1,
                        'items' => [['Root touch-up', 'صبغة جذور'], ['Full colour', 'صبغة كاملة']],
                    ],
                ],
            ],
            [
                'name' => 'Brew Lab Coffee', 'slug' => 'brewlab', 'domain' => 'brewlab.test', 'preset' => 'sand', 'icon' => 'coffee',
                'locale' => 'en', 'timezone' => 'Asia/Kuwait', 'contact' => '+965 2200 2200',
                'team' => [['Omar Rahman', 'owner'], ['Yousef Ali', 'manager'], ['Jake Miller', 'staff']],
                'first' => ['Ahmad', 'Emily', 'Khalid', 'Sophie', 'Fahad', 'Noah', 'Abdullah', 'Olivia', 'Mohammed', 'Lucas', 'Bader', 'Ava', 'Talal', 'Mia'],
                'last' => ['Saleh', 'Carter', 'Al-Ajmi', 'Turner', 'Al-Enezi', 'Bennett', 'Hamad', 'Brooks', 'Al-Shatti', 'Nasser'],
                'hours' => [7, 20], 'peaks' => [0 => 1.4, 1 => 1.4, 2 => 1.3, 3 => 1.3, 4 => 1.2, 5 => 0.6, 6 => 0.8], // Sun–Thu work week
                'programs' => [
                    [
                        'name' => ['en' => 'Coffee Card', 'ar' => 'بطاقة القهوة'],
                        'description' => ['en' => 'Buy 8 coffees, the 9th is on us.', 'ar' => 'اشترِ 8 أكواب قهوة والتاسع علينا.'],
                        'reward_title' => ['en' => 'Free coffee', 'ar' => 'قهوة مجانية'],
                        'reward_description' => ['en' => 'Any size, any drink on the coffee menu.', 'ar' => 'أي حجم وأي مشروب من قائمة القهوة.'],
                        'terms' => ['en' => 'One stamp per drink, up to 3 a day.', 'ar' => 'ختم لكل مشروب، حتى 3 أختام يوميًا.'],
                        'stamps' => 8, 'cooldown' => 30, 'per_day' => 3,
                        'items' => [['Espresso', 'إسبريسو'], ['Flat white', 'فلات وايت'], ['Cold brew', 'كولد برو']],
                    ],
                    [
                        'name' => ['en' => 'Pastry Pass', 'ar' => 'بطاقة المخبوزات'],
                        'description' => ['en' => 'Collect stamps on pastries.', 'ar' => 'اجمع الأختام مع المخبوزات.'],
                        'reward_title' => ['en' => 'Free croissant', 'ar' => 'كرواسون مجاني'],
                        'reward_description' => ['en' => 'Butter or almond croissant.', 'ar' => 'كرواسون بالزبدة أو باللوز.'],
                        'terms' => ['en' => 'Rewards are valid for 30 days.', 'ar' => 'المكافآت صالحة لمدة 30 يومًا.'],
                        'stamps' => 5, 'cooldown' => 60, 'per_day' => 1,
                        'items' => [['Croissant', 'كرواسون'], ['Cookie', 'كوكيز']],
                    ],
                ],
            ],
        ];
    }

    private function seedBusiness(array $spec, CardIssuer $issuer): void
    {
        $colors = ThemePresets::get($spec['preset']);
        $business = Business::create([
            'name' => $spec['name'], 'slug' => $spec['slug'], 'theme_preset' => $spec['preset'],
            'background_color' => $colors['background'], 'foreground_color' => $colors['foreground'], 'label_color' => $colors['label'],
            'stamp_icon' => $spec['icon'], 'default_locale' => $spec['locale'], 'timezone' => $spec['timezone'],
            'contact_email' => 'hello@'.$spec['domain'], 'contact_phone' => $spec['contact'],
        ]);
        $business->forceFill(['created_at' => now()->subDays(self::DAYS + 5)])->save();

        $employees = [];
        foreach ($spec['team'] as [$name, $role]) {
            $email = "{$role}@{$spec['domain']}";
            $user = $this->user($name, $email, $spec['locale']);
            $employees[] = Employee::create([
                'business_id' => $business->id, 'user_id' => $user->id, 'email' => $email,
                'role' => BusinessRole::from($role), 'can_scan' => true,
                'accepted_at' => now()->subDays(self::DAYS + 5), 'last_active_at' => now()->subMinutes(mt_rand(5, 600)),
            ]);
            $this->accounts[] = ['email' => $email, 'role' => "{$role} · {$spec['name']}"];
        }

        $programs = [];
        foreach ($spec['programs'] as $p) {
            $program = LoyaltyProgram::create([
                'business_id' => $business->id,
                'name' => $p['name'], 'description' => $p['description'], 'reward_title' => $p['reward_title'],
                'reward_description' => $p['reward_description'], 'terms' => $p['terms'],
                'stamps_required' => $p['stamps'], 'stamp_cooldown_minutes' => $p['cooldown'], 'max_stamps_per_day' => $p['per_day'],
                'reward_validity_days' => 90, 'is_active' => true, 'starts_at' => now()->subDays(self::DAYS + 5),
            ]);
            $items = collect($p['items'])->map(fn ($i) => LoyaltyProgramItem::create([
                'business_id' => $business->id, 'program_id' => $program->id, 'name' => ['en' => $i[0], 'ar' => $i[1]], 'is_active' => true,
            ]));
            $programs[] = [$program, $items];
        }

        // Distinct first + family name pairs, shuffled deterministically (mt_srand above).
        $names = [];
        foreach ($spec['first'] as $first) {
            foreach ($spec['last'] as $last) {
                $names[] = "{$first} {$last}";
            }
        }
        shuffle($names); // seeded by mt_srand(), so the same names every run

        for ($i = 0; $i < self::CUSTOMERS; $i++) {
            $name = $names[$i];
            // Older customers are more common than brand-new ones.
            $joined = now()->subDays((int) floor(self::DAYS * (1 - (mt_rand(0, 1000) / 1000) ** 2)))->subMinutes(mt_rand(0, 600));

            $customer = Customer::create([
                'business_id' => $business->id, 'name' => $name,
                'phone' => '+9655'.str_pad((string) (1000000 + $business->id * 100000 + $i * 37), 7, '0', STR_PAD_LEFT),
                'email' => $i % 3 === 0 ? Str::slug(Str::ascii($name) ?: 'guest').$i.'@example.test' : null,
                'locale' => $i % 4 === 0 ? ($spec['locale'] === 'ar' ? 'en' : 'ar') : $spec['locale'],
                'marketing_consent' => $i % 2 === 0,
            ]);
            $customer->forceFill(['created_at' => $joined, 'updated_at' => $joined])->saveQuietly();

            // Everyone has the main card; about a third also have the second program.
            foreach ($programs as $index => [$program, $items]) {
                if ($index > 0 && $i % 3 !== 1) {
                    continue;
                }
                $card = $issuer->issue($customer, $program);
                $card->forceFill(['created_at' => $joined])->saveQuietly();
                $this->history($business, $program, $items, $card, $employees, $joined, $spec, $index === 0 ? 1.0 : 0.45);
            }
        }
    }

    /** Daily visits from the join date to now; stamps roll into rewards, rewards get redeemed later. */
    private function history(Business $business, LoyaltyProgram $program, $items, LoyaltyCard $card, array $employees, $joined, array $spec, float $scale): void
    {
        $tz = $spec['timezone'];
        $frequency = (mt_rand(4, 32) / 100) * $scale; // chance of a visit on an ordinary day
        $stamps = 0;
        $lifetime = 0;
        $available = []; // reward ids, oldest first
        $last = null;
        $now = CarbonImmutable::now();

        for ($day = CarbonImmutable::parse($joined)->setTimezone($tz)->startOfDay(); $day->lte($now->setTimezone($tz)); $day = $day->addDay()) {
            $peak = $spec['peaks'][$day->dayOfWeek] ?? 1.0;
            if (mt_rand(0, 1000) / 1000 > $frequency * $peak) {
                continue;
            }

            [$open, $close] = $spec['hours'];
            $at = $day->setTime(mt_rand($open, $close - 1), mt_rand(0, 59))->utc();
            if ($at->lt(CarbonImmutable::parse($joined)) || $at->gt($now)) {
                continue;
            }
            $employee = $employees[array_rand($employees)];

            // A customer with a reward waiting usually spends it on this visit.
            if ($available && mt_rand(1, 100) <= 65) {
                $rewardId = array_shift($available);
                $txId = $this->tx($business, $card, $employee, TransactionType::RewardRedeemed, -1, null, $at);
                DB::table('loyalty_rewards')->where('id', $rewardId)->update(['status' => RewardStatus::Redeemed->value, 'redeemed_at' => $at, 'updated_at' => $at]);
                DB::table('reward_redemptions')->insert([
                    'business_id' => $business->id, 'reward_id' => $rewardId, 'card_id' => $card->id,
                    'employee_id' => $employee->id, 'transaction_id' => $txId, 'redeemed_at' => $at,
                ]);
            }

            $this->tx($business, $card, $employee, TransactionType::Stamp, 1, $items->random()->id, $at->addSeconds(5));
            $stamps++;
            $lifetime++;
            $last = $at->addSeconds(5);

            if ($stamps >= $program->stamps_required) {
                $stamps -= $program->stamps_required;
                $issuedAt = $at->addSeconds(6);
                $txId = $this->tx($business, $card, null, TransactionType::RewardIssued, 1, null, $issuedAt);
                $available[] = DB::table('loyalty_rewards')->insertGetId([
                    'business_id' => $business->id, 'card_id' => $card->id, 'program_id' => $program->id,
                    'title' => json_encode($program->getTranslations('reward_title'), JSON_UNESCAPED_UNICODE),
                    'status' => RewardStatus::Available->value, 'issued_transaction_id' => $txId,
                    'expires_at' => $issuedAt->addDays($program->reward_validity_days), 'created_at' => $issuedAt, 'updated_at' => $issuedAt,
                ]);
            }
        }

        $card->forceFill([
            'stamps_count' => $stamps,
            'lifetime_stamps' => $lifetime,
            'rewards_available' => count($available),
            'last_stamped_at' => $last,
        ])->saveQuietly();
    }

    private function tx(Business $business, LoyaltyCard $card, ?Employee $employee, TransactionType $type, int $quantity, ?int $itemId, $at): int
    {
        return DB::table('loyalty_transactions')->insertGetId([
            'business_id' => $business->id, 'card_id' => $card->id, 'employee_id' => $employee?->id,
            'type' => $type->value, 'quantity' => $quantity, 'program_item_id' => $itemId,
            'idempotency_key' => (string) Str::uuid(), 'ip' => '10.0.0.'.mt_rand(2, 250),
            'user_agent' => 'Demo seeder', 'created_at' => $at,
        ]);
    }

    private function user(string $name, string $email, string $locale): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make('password')]);
        $user->forceFill(['email_verified_at' => now(), 'locale' => $locale])->save();

        return $user;
    }
}
