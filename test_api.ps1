$body = @{
    username = 'johndoe'
    email = 'john.doe@example.com'
    password = 'Password123!'
    password_confirmation = 'Password123!'
    phone = '+33698765432'
    first_name = 'John'
    last_name = 'Doe'
} | ConvertTo-Json

Write-Host "=== TEST 1: REGISTER ===" -ForegroundColor Cyan
Write-Host "Request Body:"
Write-Host $body

try {
    $response = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/api/v1/auth/register' `
        -Method POST `
        -Body $body `
        -ContentType 'application/json' `
        -Headers @{Accept='application/json'}
    
    Write-Host "`nResponse Status:" $response.StatusCode -ForegroundColor Green
    Write-Host "`nResponse Body:"
    $jsonResponse = $response.Content | ConvertFrom-Json
    $jsonResponse | ConvertTo-Json -Depth 10
    
    # Save token for next requests
    $global:token = $jsonResponse.data.access_token
    Write-Host "`nToken saved:" $global:token.Substring(0, 20) "..." -ForegroundColor Yellow
    
} catch {
    Write-Host "`nError Status:" $_.Exception.Response.StatusCode.value__ -ForegroundColor Red
    Write-Host "`nError Response:"
    $reader = New-Object System.IO.StreamReader($_.Exception.Response.GetResponseStream())
    $reader.BaseStream.Position = 0
    $reader.DiscardBufferedData()
    $responseBody = $reader.ReadToEnd()
    $responseBody | ConvertFrom-Json | ConvertTo-Json -Depth 10
}

# Test 2: Get Current User
if ($global:token) {
    Write-Host "`n`n=== TEST 2: GET CURRENT USER (ME) ===" -ForegroundColor Cyan
    
    try {
        $response = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/api/v1/auth/me' `
            -Method GET `
            -Headers @{
                Accept = 'application/json'
                Authorization = "Bearer $global:token"
            }
        
        Write-Host "Response Status:" $response.StatusCode -ForegroundColor Green
        Write-Host "`nResponse Body:"
        $response.Content | ConvertFrom-Json | ConvertTo-Json -Depth 10
        
    } catch {
        Write-Host "Error Status:" $_.Exception.Response.StatusCode.value__ -ForegroundColor Red
    }
}

# Test 3: Login
Write-Host "`n`n=== TEST 3: LOGIN ===" -ForegroundColor Cyan

$loginBody = @{
    email = 'john.doe@example.com'
    password = 'Password123!'
} | ConvertTo-Json

Write-Host "Request Body:"
Write-Host $loginBody

try {
    $response = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/api/v1/auth/login' `
        -Method POST `
        -Body $loginBody `
        -ContentType 'application/json' `
        -Headers @{Accept='application/json'}
    
    Write-Host "`nResponse Status:" $response.StatusCode -ForegroundColor Green
    Write-Host "`nResponse Body:"
    $response.Content | ConvertFrom-Json | ConvertTo-Json -Depth 10
    
} catch {
    Write-Host "`nError Status:" $_.Exception.Response.StatusCode.value__ -ForegroundColor Red
    Write-Host "`nError Response:"
    $reader = New-Object System.IO.StreamReader($_.Exception.Response.GetResponseStream())
    $reader.BaseStream.Position = 0
    $reader.DiscardBufferedData()
    $responseBody = $reader.ReadToEnd()
    $responseBody | ConvertFrom-Json | ConvertTo-Json -Depth 10
}
