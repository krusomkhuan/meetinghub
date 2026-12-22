# Registers the daily automatic backup.
# Run from an elevated PowerShell. Default: runs while you are signed in to Windows.
# -Always: also runs when nobody is signed in. MySQL must then be installed as a service.
param([string]$Php = 'C:\xampp\php\php-win.exe', [string]$At = '12:00', [switch]$Always)
$ErrorActionPreference = 'Stop'
$script = Join-Path $PSScriptRoot 'backup.php'
if (-not (Test-Path $Php)) { throw "PHP not found: $Php" }
$action = New-ScheduledTaskAction -Execute $Php -Argument "`"$script`"" -WorkingDirectory $PSScriptRoot
$trigger = New-ScheduledTaskTrigger -Daily -At $At
# StartWhenAvailable: if the computer was off at that time, run once it is back on
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 1) -MultipleInstances IgnoreNew
$user = [Security.Principal.WindowsIdentity]::GetCurrent().Name
$logon = if ($Always) { 'S4U' } else { 'Interactive' }
$principal = New-ScheduledTaskPrincipal -UserId $user -LogonType $logon -RunLevel Limited
Register-ScheduledTask -TaskName 'PT Meeting Hub Backup' -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Daily database backup for PT Meeting Hub' -Force | Out-Null
Write-Output "Registered: daily at $At as $user ($logon)"
# Run once now to prove it works
Start-ScheduledTask -TaskName 'PT Meeting Hub Backup'
do { Start-Sleep 2 } while ((Get-ScheduledTask -TaskName 'PT Meeting Hub Backup').State -eq 'Running')
$info = Get-ScheduledTaskInfo -TaskName 'PT Meeting Hub Backup'
if ($info.LastTaskResult -eq 0) { Write-Output "TEST OK - next run: $($info.NextRunTime)" } else { Write-Warning "Test run failed, code $($info.LastTaskResult). Is MySQL running?" }
