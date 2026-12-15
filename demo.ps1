Set-Location $PSScriptRoot
$K = @("-f","compose.yaml","-f","compose.kafka.yaml")

function Defaults { $env:ALERT_MODE="outbox"; $env:MATCH_MODE="zset"; $env:IDEMPOTENT="on"; $env:SIM_RATE="2000"; $env:SIM_HOT_RATIO="0.02" }
function Up { docker compose up -d --build --remove-orphans --wait }
function NodeReady { if (-not (Test-Path engine\node_modules)) { Push-Location engine; npm install; Pop-Location } }
function Js { Push-Location engine; node @args; Pop-Location }
function Say($t) { Write-Host "`n>>> $t" -ForegroundColor Cyan }

function Alert {
  $b = '{"user_id":1,"symbol":"AAPL","target_price":190.3,"direction":"above"}'
  Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/alerts -ContentType "application/json" -Body $b | ConvertTo-Json
  Say "Waiting for the notification..."
  Start-Sleep 10
  docker compose logs engine --since 30s | Select-String "notify"
}
function T1 {
  Say "BEFORE (naive): expect 500 and duplicate rows"; $env:ALERT_MODE="naive"; Up; .\loadtest\test_outbox.ps1
  Read-Host "Press Enter for AFTER"
  Say "AFTER (outbox): expect 201 and one row"; $env:ALERT_MODE="outbox"; Up; .\loadtest\test_outbox.ps1
}
function T2 {
  NodeReady; $env:SIM_RATE="5000"; $env:SIM_HOT_RATIO="0.5"
  Say "BEFORE (hash)"; $env:MATCH_MODE="hash"; Up
  Js scripts/seed.js --symbol AAPL --count 100000
  Start-Sleep 10; Js scripts/bench.js --duration 30 --label before-hash
  Read-Host "Press Enter for AFTER"
  Say "AFTER (sorted set)"; $env:MATCH_MODE="zset"; Up
  Start-Sleep 10; Js scripts/bench.js --duration 30 --label after-zset
  Js scripts/seed.js --symbol AAPL --count 0
  Defaults; Up
}
function T3 {
  NodeReady
  Say "BEFORE: expect FAIL (10 notifications)"; $env:IDEMPOTENT="off"; Up; Start-Sleep 3; Js scripts/test_idempotency.js
  Read-Host "Press Enter for AFTER"
  Say "AFTER: expect PASS (exactly 1)"; $env:IDEMPOTENT="on"; Up; Start-Sleep 3; Js scripts/test_idempotency.js
}
function KafkaDemo {
  Say "Starting Kafka mode with 2 engines"
  docker compose @K up -d --build --remove-orphans --wait --scale engine=2
  Start-Sleep 20
  $d = @("exec","kafka","/opt/kafka/bin/kafka-consumer-groups.sh","--bootstrap-server","kafka:29092","--describe","--group","stock-engine")
  docker compose @K @d
  Read-Host "Press Enter to kill one engine"
  docker stop (docker compose @K ps -q engine | Select-Object -First 1)
  Say "Waiting for rebalance..."; Start-Sleep 45
  docker compose @K @d
}

Defaults
while ($true) {
  Write-Host "`n1) Start  2) Create alert  3) T1 Redis outage  4) T2 load  5) T3 duplicates  6) Kafka  0) Stop and exit" -ForegroundColor Yellow
  $c = Read-Host "Choose"
  try {
    switch ($c) {
      "1" { Defaults; Up; docker compose ps }
      "2" { Alert }
      "3" { Defaults; T1 }
      "4" { Defaults; T2 }
      "5" { Defaults; T3 }
      "6" { Defaults; KafkaDemo }
      "0" { docker compose @K down --remove-orphans; exit }
    }
  } catch { Write-Host $_ -ForegroundColor Red }
}
