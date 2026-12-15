# T1 acceptance test (Windows PowerShell). Run from the project root:  .\loadtest\test_outbox.ps1
#   ALERT_MODE=naive  in backend/.env -> shows the FAILURE (500 + duplicate rows)
#   ALERT_MODE=outbox in backend/.env -> shows the FIX     (201, one row, appears in Redis after Redis is back)
# Needs: docker compose up -d, `php artisan serve` running, `php artisan outbox:work` running (outbox mode), and user id 1 (php artisan db:seed).
$Api  = "http://localhost:8000"
$Sym  = "T1TEST"
$Body = '{"user_id":1,"symbol":"T1TEST","target_price":190,"direction":"above"}'

function Psql($q) { docker compose exec -T postgres psql -U stock_user -d stock_alerts -tAc $q }
function Post-Alert {
  try {
    $r = Invoke-WebRequest -Method Post -Uri "$Api/api/alerts" -ContentType "application/json" -Headers @{Accept="application/json"} -Body $Body -UseBasicParsing
    return [int]$r.StatusCode
  } catch { return [int]$_.Exception.Response.StatusCode }
}

Write-Host "Mode:" (Invoke-RestMethod "$Api/api/health" | ConvertTo-Json -Compress)
Psql "DELETE FROM outbox WHERE alert_id IN (SELECT id FROM alerts WHERE symbol='$Sym'); DELETE FROM alerts WHERE symbol='$Sym';" | Out-Null
docker compose exec -T redis redis-cli DEL "alerts:hash:$Sym" "alerts:z:${Sym}:above" | Out-Null

Write-Host "1) Stopping Redis..."
docker compose stop redis | Out-Null
$code = Post-Alert
Write-Host "2) Creating the alert -> HTTP $code"
if ($code -ne 201) {
  Write-Host "   Client sees an error and retries (this is what real clients do)..."
  Write-Host "3) Retry -> HTTP $(Post-Alert)"
} else {
  Write-Host "3) 201 received, the client does NOT retry."
}
Write-Host "   Alerts for $Sym in Postgres:" (Psql "SELECT count(*) FROM alerts WHERE symbol='$Sym'")

Write-Host "4) Starting Redis again..."
docker compose start redis | Out-Null
Start-Sleep -Seconds 6
$inRedis = (docker compose exec -T redis redis-cli EVAL "return redis.call('HLEN','alerts:hash:$Sym') + redis.call('ZCARD','alerts:z:${Sym}:above')" 0)
Write-Host "5) Alerts for $Sym now in Redis: $inRedis"
Write-Host "   Outbox rows still pending:" (Psql "SELECT count(*) FROM outbox WHERE processed_at IS NULL")
Write-Host ""
Write-Host "naive : HTTP 500 (twice), Postgres has 2 rows for ONE intended alert = DUPLICATES, Redis has 0."
Write-Host "outbox: HTTP 201, exactly 1 row, and after Redis is back it is in Redis (1) with pending outbox = 0."
