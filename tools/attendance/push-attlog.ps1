<#
.SYNOPSIS
  Sends punches from an exported time clock log to MEPCOM HRMIS (docs/NUP_ATTENDANCE.md).

.DESCRIPTION
  For an office PC next to a time clock that cannot send punches by itself. Point it at the
  attendance log the clock's software exports (attlog.dat / 1_attlog.dat: user, date time,
  verify, state per line) and run it from Task Scheduler, e.g. every 15 minutes.
  Sending the same punches again is harmless: the HRMIS keeps each punch once.

  The API token is read from the environment variable HRMIS_ATTENDANCE_TOKEN (set it for the
  account that runs the task; never write it into this file). The token must belong to the API
  client set on the time clock at /admin/attendance/setup, with the attendance.write scope.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File push-attlog.ps1 -Url https://hrmis.example -Device MEPCOM-HQ-1 -Log C:\ZK\1_attlog.dat -Days 3
#>
param(
    [Parameter(Mandatory = $true)][string]$Url,
    [Parameter(Mandatory = $true)][string]$Device,
    [Parameter(Mandatory = $true)][string]$Log,
    [int]$Days = 3          # only lines from the last N days are sent
)
$ErrorActionPreference = 'Stop'
$token = $env:HRMIS_ATTENDANCE_TOKEN
if (-not $token) { throw 'Set HRMIS_ATTENDANCE_TOKEN for this account first.' }
if (-not (Test-Path $Log)) { throw "Log file not found: $Log" }

$since = (Get-Date).AddDays(-$Days).ToString('yyyy-MM-dd')
$punches = @()
foreach ($line in Get-Content -Path $Log) {
    if ($line -match '^\s*(\S+)\s+(\d{4}-\d{2}-\d{2})\s+(\d{1,2}:\d{2}(?::\d{2})?)(?:\s+(\d+))?(?:\s+(\d+))?') {
        if ($Matches[2] -lt $since) { continue }
        $p = @{ user = $Matches[1]; time = "$($Matches[2]) $($Matches[3])" }
        if ($Matches[5]) { $p.direction = $Matches[5] }
        $punches += $p
    }
}
if ($punches.Count -eq 0) { Write-Output 'No punches in the period.'; exit 0 }

$endpoint = $Url.TrimEnd('/') + '/api/v1/attendance/punches'
$headers = @{ Authorization = "Bearer $token"; Accept = 'application/json' }
$accepted = 0; $duplicates = 0; $rejected = 0
for ($i = 0; $i -lt $punches.Count; $i += 500) {
    $batch = $punches[$i..([Math]::Min($i + 499, $punches.Count - 1))]
    $body = @{ device = $Device; punches = @($batch) } | ConvertTo-Json -Depth 4
    $r = Invoke-RestMethod -Method Post -Uri $endpoint -Headers $headers -ContentType 'application/json' -Body $body
    $accepted += $r.accepted; $duplicates += $r.duplicates; $rejected += @($r.rejected).Count
}
Write-Output "Sent $($punches.Count): $accepted new, $duplicates already on record, $rejected refused."
