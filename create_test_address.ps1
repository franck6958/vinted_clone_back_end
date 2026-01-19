# Script pour créer une adresse de test via Tinker

$tinkerCommand = @"
`$user = App\Models\User::first();
`$address = App\Models\UserAddress::create([
    'user_id' => `$user->id,
    'label' => 'Domicile',
    'full_name' => `$user->name,
    'phone' => '+33612345678',
    'address_line1' => '123 Rue de Test',
    'address_line2' => 'Appartement 4B',
    'city' => 'Paris',
    'postal_code' => '75001',
    'country' => 'France',
    'is_default' => true
]);
echo 'Adresse créée avec ID: ' . `$address->id;
"@

Write-Host "Création d'une adresse de test..." -ForegroundColor Cyan
Write-Host $tinkerCommand | php artisan tinker
