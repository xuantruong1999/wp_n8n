<#
.SYNOPSIS
    Brings up the local stack and provisions WordPress. Safe to run again.

.DESCRIPTION
    1. Creates .env from .env.example and fills empty *_PASSWORD values (first run only).
    2. Starts the containers and waits until they are healthy.
    3. Installs WordPress, MainWP Dashboard, MainWP Child and GeneratePress where missing.

    Run from any folder:
        powershell -ExecutionPolicy Bypass -File .\scripts\setup.ps1
    If the file is blocked after a download: Unblock-File .\scripts\setup.ps1

    Works on Windows PowerShell 5.1 and PowerShell 7. Passwords are never printed;
    they live in .env only.
#>
[CmdletBinding()]
param()

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$sites = @(
    @{ Role = 'dashboard'; Cli = 'wpcli-mainwp'; HostName = 'mainwp.test'; Title = 'MainWP Dashboard'; Plugin = 'mainwp';       Theme = $null }
    @{ Role = 'child';     Cli = 'wpcli-site01'; HostName = 'site01.test'; Title = 'Site 01';          Plugin = 'mainwp-child'; Theme = 'generatepress' }
    @{ Role = 'child';     Cli = 'wpcli-site02'; HostName = 'site02.test'; Title = 'Site 02';          Plugin = 'mainwp-child'; Theme = 'generatepress' }
    @{ Role = 'child';     Cli = 'wpcli-site03'; HostName = 'site03.test'; Title = 'Site 03';          Plugin = 'mainwp-child'; Theme = 'generatepress' }
)
$dashboardCli    = 'wpcli-mainwp'
$extensionPlugin = 'company-mainwp-extension'   # bind-mounted into the Dashboard by docker-compose.yml
$companionPlugin = 'company-mainwp-companion'

function New-RandomPassword {
    # Letters and digits only: safe inside SQL, YAML, shell and URLs without quoting.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $bytes = New-Object byte[] 32
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    $chars = foreach ($b in $bytes) { $alphabet[$b % $alphabet.Length] }
    return -join $chars
}

function Initialize-EnvFile {
    if (-not (Test-Path '.env')) {
        Copy-Item '.env.example' '.env'
        Write-Host 'Created .env from .env.example'
    }
    $filled = 0
    $lines = foreach ($line in Get-Content '.env') {
        if ($line -match '^([A-Z0-9_]*PASSWORD)=\s*$') {
            $filled++
            "$($Matches[1])=$(New-RandomPassword)"
        } else {
            $line
        }
    }
    if ($filled -gt 0) {
        # ASCII: Windows PowerShell 5.1 would otherwise add a BOM that Compose reads as part of the first key.
        Set-Content -Path '.env' -Value $lines -Encoding ASCII
        Write-Host "Generated $filled password(s) in .env"
    }
}

function Read-EnvFile {
    $values = @{}
    foreach ($line in Get-Content '.env') {
        if ($line -match '^([A-Za-z0-9_]+)=(.*)$') { $values[$Matches[1]] = $Matches[2].Trim() }
    }
    return $values
}

function Invoke-Docker {
    # $Label is what gets reported on failure; the arguments may hold a password.
    param([string]$Label, [string[]]$Arguments)
    & docker @Arguments
    if ($LASTEXITCODE -ne 0) { throw "Failed: $Label (exit code $LASTEXITCODE)" }
}

function Invoke-Wp {
    param([string]$Cli, [string]$Label, [string[]]$WpArguments)
    Invoke-Docker -Label "$Cli - $Label" -Arguments (@('compose', 'run', '--rm', '-T', $Cli, 'wp') + $WpArguments)
}

function Test-Wp {
    param([string]$Cli, [string[]]$WpArguments)
    & docker (@('compose', 'run', '--rm', '-T', $Cli, 'wp') + $WpArguments) 2>$null | Out-Null
    return ($LASTEXITCODE -eq 0)
}

function Invoke-WpScript {
    # Pipes scripts\wp\<Script> to `wp eval-file -` and returns its last output line.
    # Secrets go in as environment variables, never as command-line arguments.
    param([string]$Cli, [string]$Script, [string[]]$ScriptArguments = @(), [hashtable]$Environment = @{})
    $dockerArgs = @('compose', 'run', '--rm', '-T')
    foreach ($name in $Environment.Keys) {
        Set-Item -Path "Env:$name" -Value $Environment[$name]
        $dockerArgs += @('-e', $name)
    }
    try {
        $output = Get-Content -Raw (Join-Path $PSScriptRoot "wp\$Script") |
            & docker ($dockerArgs + @($Cli, 'wp', 'eval-file', '-') + $ScriptArguments) 2>$null
    } finally {
        foreach ($name in $Environment.Keys) { Remove-Item -Path "Env:$name" }
    }
    if ($LASTEXITCODE -ne 0) { throw "Failed: $Cli - $Script (exit code $LASTEXITCODE)" }
    return (@($output) | Select-Object -Last 1)
}

function Get-MissingHostNames {
    $hostsPath = Join-Path $env:SystemRoot 'System32\drivers\etc\hosts'
    $content = ''
    if (Test-Path $hostsPath) { $content = (Get-Content $hostsPath) -join "`n" }
    $names = @('mainwp.test', 'site01.test', 'site02.test', 'site03.test')
    return @($names | Where-Object { $content -notmatch "(?m)^\s*127\.0\.0\.1\s+.*\b$([regex]::Escape($_))\b" })
}

# --- 1. Preflight -----------------------------------------------------------
& docker info --format '{{.ServerVersion}}' 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Docker is not running. Start Docker Desktop and run this script again.' }

Initialize-EnvFile
$envValues = Read-EnvFile

$port = $envValues['HTTP_PORT']
if (-not $port) { $port = '80' }
$portSuffix = ''
if ($port -ne '80') { $portSuffix = ":$port" }

# --- 2. Containers ----------------------------------------------------------
Write-Host 'Starting containers (first run pulls the images)...'
Invoke-Docker -Label 'docker compose up' -Arguments @('compose', 'up', '-d', '--wait')

# --- 3. WordPress -----------------------------------------------------------
foreach ($site in $sites) {
    $cli = $site.Cli
    $url = "http://$($site.HostName)$portSuffix"

    if (Test-Wp -Cli $cli -WpArguments @('core', 'is-installed')) {
        Write-Host "$($site.HostName): WordPress already installed"
    } else {
        Write-Host "$($site.HostName): installing WordPress"
        Invoke-Wp -Cli $cli -Label 'core install' -WpArguments @(
            'core', 'install',
            "--url=$url",
            "--title=$($site.Title)",
            "--admin_user=$($envValues['WP_ADMIN_USER'])",
            "--admin_password=$($envValues['WP_ADMIN_PASSWORD'])",
            "--admin_email=$($envValues['WP_ADMIN_EMAIL'])",
            '--skip-email'
        )
        Invoke-Wp -Cli $cli -Label 'permalinks' -WpArguments @('rewrite', 'structure', '/%postname%/')
    }

    if (-not (Test-Wp -Cli $cli -WpArguments @('plugin', 'is-active', $site.Plugin))) {
        Write-Host "$($site.HostName): installing plugin $($site.Plugin)"
        Invoke-Wp -Cli $cli -Label "plugin $($site.Plugin)" -WpArguments @('plugin', 'install', $site.Plugin, '--activate')
    }

    if ($site.Theme -and -not (Test-Wp -Cli $cli -WpArguments @('theme', 'is-active', $site.Theme))) {
        Write-Host "$($site.HostName): installing theme $($site.Theme)"
        Invoke-Wp -Cli $cli -Label "theme $($site.Theme)" -WpArguments @('theme', 'install', $site.Theme, '--activate')
    }

    # .env is the source of truth for the sandbox administrator password.
    $sync = Invoke-WpScript -Cli $cli -Script 'sync-admin-password.php' -ScriptArguments @($envValues['WP_ADMIN_USER']) `
        -Environment @{ WP_ADMIN_PASSWORD = $envValues['WP_ADMIN_PASSWORD'] }
    if ($sync -eq 'updated') { Write-Host "$($site.HostName): administrator password set from .env" }

    if ($site.Role -eq 'dashboard') {
        if (-not (Test-Wp -Cli $cli -WpArguments @('plugin', 'is-active', $extensionPlugin))) {
            Write-Host "$($site.HostName): activating $extensionPlugin"
            Invoke-Wp -Cli $cli -Label "plugin $extensionPlugin" -WpArguments @('plugin', 'activate', $extensionPlugin)
        }
        continue
    }

    # Child site. Connect in the same run as the activation: MainWP Child
    # deactivates itself when it is not connected within 20 minutes.
    $connect = Invoke-WpScript -Cli $dashboardCli -Script 'connect-site.php' `
        -ScriptArguments @($url, $site.Title, $envValues['WP_ADMIN_USER']) `
        -Environment @{ CHILD_ADMIN_PASSWORD = $envValues['WP_ADMIN_PASSWORD'] } | ConvertFrom-Json
    if ($connect.siteid -gt 0) {
        Write-Host "$($site.HostName): connected to the Dashboard (site id $($connect.siteid))"
    } elseif ($connect.error -match 'already connected') {
        Write-Host "$($site.HostName): already connected to the Dashboard"
    } else {
        throw "$($site.HostName): could not connect to the Dashboard: $(($connect.error -split "`n")[0].Trim())"
    }

    # Development install from the repo. Stage 3 (MW-03) replaces this with MainWP's own ZIP deployment.
    # The copy runs every time so the site always has the repo's current code.
    $source = Join-Path $root "mainwp\$companionPlugin"
    $target = "wp-content/plugins/$companionPlugin"
    Invoke-Docker -Label "$cli - copy $companionPlugin" -Arguments @(
        'compose', 'run', '--rm', '-T', '-v', "${source}:/src:ro", $cli,
        'sh', '-c', "rm -rf $target && cp -r /src $target"
    )
    if (-not (Test-Wp -Cli $cli -WpArguments @('plugin', 'is-active', $companionPlugin))) {
        Write-Host "$($site.HostName): activating $companionPlugin"
        Invoke-Wp -Cli $cli -Label "plugin $companionPlugin" -WpArguments @('plugin', 'activate', $companionPlugin)
    }
}

# --- 4. Result --------------------------------------------------------------
Write-Host ''
Write-Host 'Stack is up:'
foreach ($site in $sites) { Write-Host "  http://$($site.HostName)$portSuffix/wp-admin/" }
Write-Host "Sign in as '$($envValues['WP_ADMIN_USER'])'; the password is WP_ADMIN_PASSWORD in .env."

$missing = Get-MissingHostNames
if ($missing.Count -gt 0) {
    Write-Host ''
    Write-Warning 'The browser cannot reach these sites yet. Add this line to C:\Windows\System32\drivers\etc\hosts (as Administrator):'
    Write-Host "  127.0.0.1 $($missing -join ' ')"
}
