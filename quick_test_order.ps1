# Test rapide de création de commande
# Modifiez ces valeurs selon vos données

$baseUrl = "http://127.0.0.1:8000/api/v1"

# VOS IDENTIFIANTS
$email = "test@example.com"      # ← MODIFIEZ ICI
$password = "password123"         # ← MODIFIEZ ICI

Write-Host "`n=== LOGIN ===" -ForegroundColor Cyan
$loginData = @{
    email = $email
    password = $password
} | ConvertTo-Json

try {
    $loginResponse = Invoke-RestMethod -Uri "$baseUrl/auth/login" -Method Post -Body $loginData -ContentType "application/json"
    $token = $loginResponse.data.access_token
    Write-Host "✓ Connecté avec succès" -ForegroundColor Green
} catch {
    Write-Host "✗ Erreur de connexion: $($_.Exception.Message)" -ForegroundColor Red
    exit
}

$headers = @{
    "Authorization" = "Bearer $token"
    "Accept" = "application/json"
    "Content-Type" = "application/json"
}

# CRÉER UNE COMMANDE
Write-Host "`n=== CRÉATION DE COMMANDE ===" -ForegroundColor Cyan

# Données de la commande - MODIFIEZ product_id et shipping_address_id
$orderData = @{
    product_id = 1              # ← MODIFIEZ avec un ID de produit valide
    shipping_address_id = 1     # ← MODIFIEZ avec un ID d'adresse valide
    quantity = 1
    shipping_cost = 5.00
} | ConvertTo-Json

Write-Host "Envoi de la requête..." -ForegroundColor Yellow

try {
    $response = Invoke-RestMethod -Uri "$baseUrl/orders" -Method Post -Body $orderData -Headers $headers
    
    Write-Host "`n✓ COMMANDE CRÉÉE AVEC SUCCÈS!" -ForegroundColor Green
    Write-Host "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" -ForegroundColor Green
    Write-Host "Order ID: $($response.data.id)"
    Write-Host "Status: $($response.data.status)"
    Write-Host "Total: $($response.data.total) €"
    Write-Host "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" -ForegroundColor Green
    
    Write-Host "`nDétails complets:" -ForegroundColor Cyan
    $response.data | ConvertTo-Json -Depth 5
    
} catch {
    Write-Host "`n✗ ERREUR" -ForegroundColor Red
    Write-Host "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" -ForegroundColor Red
    
    if ($_.ErrorDetails.Message) {
        $errorDetails = $_.ErrorDetails.Message | ConvertFrom-Json
        Write-Host "Message: $($errorDetails.message)" -ForegroundColor Yellow
        
        if ($errorDetails.errors) {
            Write-Host "`nErreurs de validation:" -ForegroundColor Yellow
            $errorDetails.errors | ConvertTo-Json -Depth 3
        }
    } else {
        Write-Host $_.Exception.Message -ForegroundColor Yellow
    }
}
