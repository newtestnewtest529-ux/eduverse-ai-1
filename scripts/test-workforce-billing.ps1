param(
    [string]$BaseUrl = 'http://localhost:8080',
    [Parameter(Mandatory=$true)][string]$WorkspaceSlug,
    [Parameter(Mandatory=$true)][string]$OperatorSlug,
    [switch]$CreateTestCheckout
)
$ErrorActionPreference = 'Stop'
$uri = [uri]$BaseUrl
if (-not $uri.IsLoopback) { throw 'Run this test against an isolated localhost instance only.' }
$api = $BaseUrl.TrimEnd('/') + '/api/v1'
function Get-AuthHeaders([string]$slug, [string]$prompt) {
    $secure = Read-Host $prompt -AsSecureString
    $ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
    try {
        $token = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($ptr)
        return @{ Authorization = "Bearer $token"; 'X-Tenant-Slug' = $slug }
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($ptr)
    }
}
function Assert-Status([string]$method,[string]$path,[hashtable]$headers,[int[]]$expected,$body=$null) {
    $params = @{ Method=$method; Uri="$api$path"; Headers=$headers; ContentType='application/json'; UseBasicParsing=$true; ErrorAction='Stop' }
    if ($null -ne $body) { $params.Body = ($body | ConvertTo-Json -Compress) }
    try { $response = Invoke-WebRequest @params; $status = [int]$response.StatusCode }
    catch {
        if ($null -eq $_.Exception.Response) { throw }
        $status = [int]$_.Exception.Response.StatusCode
    }
    if ($expected -notcontains $status) { throw "$method $path returned $status; expected $expected" }
    Write-Host "PASS $method $path ($status)"
}
$workspace = Get-AuthHeaders $WorkspaceSlug 'Workspace owner bearer token (not a platform operator)'
$operator = Get-AuthHeaders $OperatorSlug 'Platform operator bearer token'
try {
    $ledger = Invoke-RestMethod -Uri "$api/ai/workforce/test-billing" -Headers $workspace
    if ($ledger.mode -ne 'test') { throw 'Workspace ledger did not identify itself as test mode.' }
    Write-Host 'PASS workspace sandbox ledger'
    $platformLedger = Invoke-RestMethod -Uri "$api/platform/ai/workforce/test-billing" -Headers $operator
    if ($platformLedger.mode -ne 'test') { throw 'Platform ledger did not identify itself as test mode.' }
    Write-Host 'PASS platform sandbox ledger'
    Assert-Status 'GET' '/platform/ai/workforce/test-billing' $workspace @(403)
    Assert-Status 'GET' '/ai/workforce/test-billing' @{} @(401)
    # Disabled test settings fail closed (503); configured settings reject unsigned payload (401).
    Assert-Status 'POST' '/webhooks/razorpay/workforce-test' @{} @(401,503) @{event='payment_link.paid'}
    Assert-Status 'POST' '/ai/workforce/test-checkout' $workspace @(400,503) @{offer_key='ai_companion';offer_revision=1;request_key='test-request-123';amount_paise=1}
    if ($ledger.checkout_ready -and $ledger.offers.Count -gt 0) {
        $offer = $ledger.offers[0]
        Assert-Status 'POST' '/ai/workforce/test-checkout' $workspace @(400,409) @{offer_key=$offer.key;offer_revision=($offer.revision+1);request_key=[guid]::NewGuid().ToString()}
    }
    if ($CreateTestCheckout) {
        if (-not $ledger.checkout_ready -or $ledger.offers.Count -eq 0) { throw 'No configured eligible sandbox offer.' }
        $offer = $ledger.offers[0]
        $quote = @{offer_key=$offer.key;offer_revision=$offer.revision;request_key=[guid]::NewGuid().ToString()}
        $body = $quote | ConvertTo-Json -Compress
        $first = Invoke-RestMethod -Method Post -Uri "$api/ai/workforce/test-checkout" -Headers $workspace -ContentType 'application/json' -Body $body
        $again = Invoke-RestMethod -Method Post -Uri "$api/ai/workforce/test-checkout" -Headers $workspace -ContentType 'application/json' -Body $body
        if ($first.id -ne $again.id -or $first.amount_paise -ne $offer.amount_paise -or $first.mode -ne 'test') { throw 'Idempotency or exact quote failed.' }
        if ($first.status -ne 'pending' -or $first.checkout_url -notmatch '^https://rzp[.]io/[A-Za-z0-9/_-]+$') { throw 'Provider checkout not ready. Reconcile the durable test order through the operator UI.' }
        Write-Host "PASS idempotent hosted sandbox checkout: order #$($first.id)"
        Assert-Status 'POST' "/platform/ai/workforce/test-billing/$($first.id)/reconcile" $workspace @(403) @{}
    }
    Write-Host 'Sandbox API smoke checks passed. Complete the hosted payment and webhook checklist manually.'
} finally {
    Remove-Variable workspace,operator -ErrorAction SilentlyContinue
}
