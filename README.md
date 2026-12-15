# 📈 Real-Time Stock Price Alert System
"Notify me when stock X reaches $190." Laravel · Node.js · PostgreSQL · Redis · Kafka (bonus) · Docker

**Targets:** 5,000 symbols · 5M users · ~1 price/s per symbol · notification in under 1 s

## Architecture
![architecture](docs/1-architecture.png)
### Bonus: Kafka
![kafka](docs/2-kafka.png)

## Quick demo
Double-click `demo.bat` and pick a number.

## How to run (Windows PowerShell)
![run](docs/6-how-to-run.png)

Run all commands from the project root. Base system:
```powershell
docker compose up -d --build
```
With Kafka (bonus):
```powershell
docker compose -f compose.yaml -f compose.kafka.yaml up -d --build
```
Create an alert, then watch it fire:
```powershell
Invoke-RestMethod -Method Post -Uri http://localhost:8000/api/alerts -ContentType "application/json" -Body '{"user_id":1,"symbol":"AAPL","target_price":190.3,"direction":"above"}'
docker compose logs -f engine          # base: look for [notify]
docker compose logs -f notifier        # Kafka mode
```
Stats: http://localhost:9100/stats (Kafka mode: notifier on :9102).
To switch between base and Kafka, run `docker compose down --remove-orphans` first.

## The three failures
| | |
|---|---|
| ![T1](docs/3-outbox.png) | ![T2](docs/4-sorted-set.png) |

![T3](docs/5-idempotency.png)

Host scripts need Node 22: run `cd engine; npm install` once.

**T1, Redis outage** (base mode)
```powershell
$env:ALERT_MODE="naive";  docker compose up -d; .\loadtest\test_outbox.ps1   # 500 + duplicates
$env:ALERT_MODE="outbox"; docker compose up -d; .\loadtest\test_outbox.ps1   # 201, one row
```
**T2, load** (base mode)
```powershell
$env:MATCH_MODE="hash"; $env:SIM_RATE="5000"; $env:SIM_HOT_RATIO="0.5"; docker compose up -d
cd engine; node scripts/seed.js --symbol AAPL --count 100000
node scripts/bench.js --duration 30 --label before-hash
$env:MATCH_MODE="zset"; docker compose up -d
node scripts/bench.js --duration 30 --label after-zset; cd ..
```
**T3, duplicates** (in `engine/`; in Kafka mode first set `$env:BUS="kafka"`)
```powershell
$env:IDEMPOTENT="off"; docker compose up -d; node scripts/test_idempotency.js   # FAIL: 10
$env:IDEMPOTENT="on";  docker compose up -d; node scripts/test_idempotency.js   # PASS: 1
```
In Kafka mode add `-f ../compose.yaml -f ../compose.kafka.yaml` to those `docker compose` commands.

## Kafka acceptance test
```powershell
$k = "-f","compose.yaml","-f","compose.kafka.yaml"
docker compose @k up -d --scale engine=2
docker compose @k exec kafka /opt/kafka/bin/kafka-consumer-groups.sh --bootstrap-server kafka:29092 --describe --group stock-engine   # partitions + lag
docker stop (docker compose @k ps -q engine | Select-Object -First 1)
```
Run the describe command again: the remaining engine owns all 12 partitions.

## Benchmarks (measured on my machine)
| Metric | Before (hash) | After (sorted set) |
|---|---|---|
| Engine busy % | | |
| Price lag p99 (ms) | | |
| Prices processed / s | | |

## Project layout
| Path | Role |
|---|---|
| `backend/` | API, outbox worker, cache warm-up |
| `engine/matchingEngine.js` | matching + notification |
| `engine/bus.js`, `engine/kafkaWorkers.js` | Kafka: topics, retries, DLQ, outbox relay |
| `engine/scripts/`, `loadtest/` | tests and benchmarks |

## Known limitations
- Base mode runs one engine; horizontal scaling needs Kafka mode.
- Alert status update and notification insert are not one transaction; a crash between them loses that notification.
- Notifications are a mock (table, log, Redis pub/sub).
