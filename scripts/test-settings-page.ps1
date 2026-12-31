<#
.SYNOPSIS
    End-to-end test of the Site settings page: signs in to the Dashboard,
    submits the real form, and checks each result against the child sites themselves.
    Scenarios 1-9 work on site01; 10-13 work across the three sites.

.DESCRIPTION
    Needs the stack running (scripts\setup.ps1) and the *.test names in the hosts file.
    Changes the child sites' settings during the run and restores them at the end.

        powershell -ExecutionPolicy Bypass -File .\scripts\test-settings-page.ps1
    If the file is blocked after a download: Unblock-File .\scripts\test-settings-page.ps1

    Works on Windows PowerShell 5.1 and PowerShell 7. The password is read from
    .env and never printed.
#>
[CmdletBinding()]
param()

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$dashboard = 'http://mainwp.test'
$pageUrl   = "$dashboard/wp-admin/admin.php?page=Extensions-Company-Mainwp-Extension"
$siteCli   = 'wpcli-site01'
$siteSvc   = 'wordpress01'
$siteId    = 1
# Site ids are the ones MainWP gave the sites when scripts\setup.ps1 connected them.
$children  = @(
    @{ Id = 1; Cli = 'wpcli-site01'; Svc = 'wordpress01' }
    @{ Id = 2; Cli = 'wpcli-site02'; Svc = 'wordpress02' }
    @{ Id = 3; Cli = 'wpcli-site03'; Svc = 'wordpress03' }
)
$allSites  = @(1, 2, 3)
# What scenarios 10-13 change on site02 and site03.
$sharedOptions = 'blogname', 'blogdescription', 'posts_per_page'
$options   = @{ title = 'blogname'; tagline = 'blogdescription'; timezone = 'timezone_string'; language = 'WPLANG'; date_format = 'date_format'; time_format = 'time_format' }
# Settings of the other sections: the contract field is the option name.
$moreOptions = 'posts_per_page', 'default_comment_status', 'thread_comments', 'thumbnail_size_w', 'blog_public', 'moderation_keys', 'permalink_structure'
$script:failures = 0

function Get-EnvValue([string]$Name) {
    $line = Get-Content '.env' | Where-Object { $_ -match "^$Name=" } | Select-Object -First 1
    return ($line -replace "^$Name=", '').Trim()
}

function Get-SiteOption([string]$Option, [string]$Cli = $siteCli) {
    # Read straight from the child site, independent of what the page reports.
    $value = & docker compose run --rm -T $Cli wp option get $Option 2>$null
    return (@($value) -join "`n").Trim()
}

function Set-SiteOption([string]$Option, [string]$Value, [string]$Cli = $siteCli) {
    & docker compose run --rm -T $Cli wp option update $Option $Value 2>$null | Out-Null
}

function Assert-Equal([string]$Name, $Expected, $Actual) {
    if ("$Expected" -eq "$Actual") {
        Write-Host "  PASS  $Name"
    } else {
        $script:failures++
        Write-Host "  FAIL  $Name (expected '$Expected', got '$Actual')"
    }
}

function ConvertTo-FormBody([int[]]$Sites, [hashtable]$Settings, [string]$Action, [string]$Nonce) {
    $pairs = @("company_action=$Action", "_wpnonce=$Nonce")
    foreach ($id in $Sites) { $pairs += "sites%5B%5D=$id" }
    foreach ($field in $Settings.Keys) {
        $pairs += "change%5B$field%5D=1"
        $pairs += "value%5B$field%5D=" + [uri]::EscapeDataString($Settings[$field])
    }
    return ($pairs -join '&')
}

function Submit-Form([hashtable]$Settings, [string]$Action, [string]$Nonce = $script:nonce, [int[]]$Sites = @($siteId)) {
    $body = ConvertTo-FormBody -Sites $Sites -Settings $Settings -Action $Action -Nonce $Nonce
    $lines = & curl.exe -s -b $cookieJar -w '\n%{http_code}' --data $body $pageUrl
    $http = [int]$lines[-1]
    if ($http -ne 200) { return @{ Http = $http; Summary = ''; Rows = @{} } }
    $html = $lines -join "`n"

    $summary = ''
    if ($html -match '<div class="ui (\w+) message" id="company-mainwp-summary">') { $summary = $Matches[1] }

    # Rows: by field, for a one-site run. SiteRows: by "<site id>:<field>".
    $rows = @{}
    $siteRows = @{}
    foreach ($m in [regex]::Matches($html, '<tr class="[^"]*" data-site="(\d+)"(?: data-field="([^"]+)")? data-status="([^"]+)"')) {
        $key = $m.Groups[2].Value
        if (-not $key) { $key = 'site' }
        $rows[$key] = $m.Groups[3].Value
        $siteRows["$($m.Groups[1].Value):$key"] = $m.Groups[3].Value
    }
    $retrySites = @()
    $retryForm = [regex]::Match($html, 'id="company-mainwp-retry">([\s\S]*?)</form>').Groups[1].Value
    foreach ($m in [regex]::Matches($retryForm, 'name="sites\[\]" value="(\d+)"')) { $retrySites += $m.Groups[1].Value }
    return @{ Http = 200; Summary = $summary; Rows = $rows; SiteRows = $siteRows; RetrySites = ($retrySites -join ','); HasRetry = ($html -match 'id="company-mainwp-retry"'); HasConfirm = ($html -match 'id="company-mainwp-confirm"') }
}

# --- Sign in and open the page ------------------------------------------------
Write-Host 'Signing in to the Dashboard'
# curl.exe (part of Windows) behaves the same under PowerShell 5.1 and 7; the 5.1
# web cmdlets drop WordPress's sign-in cookies. Credentials go in through a
# short-lived file, not on the command line.
$cookieJar = Join-Path ([IO.Path]::GetTempPath()) "company-mainwp-test-$PID.cookies"
$loginBody = Join-Path ([IO.Path]::GetTempPath()) "company-mainwp-test-$PID.login"
try {
    [IO.File]::WriteAllText($loginBody, ('log={0}&pwd={1}&wp-submit=Log+In' -f
        [uri]::EscapeDataString((Get-EnvValue 'WP_ADMIN_USER')), [uri]::EscapeDataString((Get-EnvValue 'WP_ADMIN_PASSWORD'))))
    & curl.exe -s --data "@$loginBody" -c $cookieJar -o NUL "$dashboard/wp-login.php"
} finally {
    Remove-Item $loginBody -ErrorAction SilentlyContinue
}
$page = (& curl.exe -s -b $cookieJar $pageUrl) -join "`n"
if ($page -notmatch 'id="company-mainwp-form"') { throw 'Sign-in failed or the General settings page did not render.' }
if ($page -notmatch 'id="company-mainwp-form">\s*<input type="hidden" id="_wpnonce" name="_wpnonce" value="([a-f0-9]+)"') { throw 'No nonce found in the form.' }
$script:nonce = $Matches[1]
foreach ($id in $allSites) {
    Assert-Equal "page renders inside MainWP with site $id listed" $true ($page.Contains('id="company-site-' + $id + '"'))
}

$original = @{}
foreach ($field in $options.Keys) { $original[$field] = Get-SiteOption $options[$field] }
foreach ($option in $moreOptions) { $original[$option] = Get-SiteOption $option }
$sharedOriginal = @{}
foreach ($child in $children) {
    foreach ($option in $sharedOptions) { $sharedOriginal["$($child.Id):$option"] = Get-SiteOption $option $child.Cli }
}
$createdPages = @()
$stamp = Get-Date -Format 'HHmmss'

Write-Host '0. The page loads the current settings of the site'
# Whether a value is also prefilled depends on the sites agreeing; scenario 11 covers that.
foreach ($field in 'title', 'date_format', 'time_format') {
    $cell = [regex]::Match($page, '<td data-current="' + $field + '">([\s\S]*?)</td>').Groups[1].Value
    Assert-Equal "site01's $field is shown as a current value" $true ($cell.Contains([System.Net.WebUtility]::HtmlEncode($original[$field])))
}
Assert-Equal 'every site answered the read' $allSites.Count ([regex]::Matches($page, 'data-read-error=""').Count)
foreach ($section in 'general', 'writing', 'reading', 'discussion', 'media', 'permalinks') {
    Assert-Equal "tab $section is offered" $true ($page -match "data-section=""$section""")
}
Assert-Equal 'a choice setting is offered as a dropdown' $true ($page -match '<select name="value\[default_comment_status\]"')

try {
    Write-Host '1. Preview changes nothing'
    $r = Submit-Form @{ title = "Preview $stamp" } 'preview'
    Assert-Equal 'summary is informational' 'blue' $r.Summary
    Assert-Equal 'row says ready' 'ready' $r.Rows['title']
    Assert-Equal 'apply button offered under the preview' $true $r.HasConfirm
    Assert-Equal 'site title untouched' $original['title'] (Get-SiteOption 'blogname')

    Write-Host '2. Apply five settings'
    $new = @{ title = "Central $stamp"; tagline = "Managed $stamp"; timezone = 'Asia/Ho_Chi_Minh'; date_format = 'd/m/Y'; time_format = 'H:i' }
    $r = Submit-Form $new 'apply'
    Assert-Equal 'summary is success' 'green' $r.Summary
    foreach ($field in $new.Keys) {
        Assert-Equal "$field stored on the site" $new[$field] (Get-SiteOption $options[$field])
    }

    Write-Host '3. Apply the same values again'
    $r = Submit-Form $new 'apply'
    Assert-Equal 'summary is success' 'green' $r.Summary
    Assert-Equal 'title reported as already set' 'unchanged' $r.Rows['title']

    Write-Host '4. One invalid value blocks the whole run'
    $r = Submit-Form @{ title = "Blocked $stamp"; timezone = 'Mars/Olympus' } 'apply'
    Assert-Equal 'summary is rejection' 'red' $r.Summary
    Assert-Equal 'no apply button after a rejection' $false $r.HasConfirm
    Assert-Equal 'timezone row is invalid' 'invalid' $r.Rows['timezone']
    Assert-Equal 'title not changed' $new['title'] (Get-SiteOption 'blogname')
    Assert-Equal 'timezone not changed' 'Asia/Ho_Chi_Minh' (Get-SiteOption 'timezone_string')

    Write-Host '5. Language: the pack is installed, then the default is restored'
    $r = Submit-Form @{ language = 'vi' } 'apply'
    Assert-Equal 'summary is success' 'green' $r.Summary
    Assert-Equal 'WPLANG is vi' 'vi' (Get-SiteOption 'WPLANG')
    $r = Submit-Form @{ language = 'xx_YY' } 'apply'
    Assert-Equal 'unknown locale rejected' 'invalid' $r.Rows['language']
    $r = Submit-Form @{ language = 'en_US' } 'apply'
    Assert-Equal 'WPLANG back to default (empty)' '' (Get-SiteOption 'WPLANG')

    Write-Host '6. Site offline, then retry'
    & docker compose stop $siteSvc 2>$null | Out-Null
    $r = Submit-Form @{ tagline = "Retry $stamp" } 'apply'
    Assert-Equal 'site reported as failed' 'site_error' $r.Rows['site']
    Assert-Equal 'retry button offered' $true $r.HasRetry
    & docker compose up -d --wait $siteSvc 2>$null | Out-Null
    $r = Submit-Form @{ tagline = "Retry $stamp" } 'apply'
    Assert-Equal 'retry succeeds' 'green' $r.Summary
    Assert-Equal 'tagline stored after retry' "Retry $stamp" (Get-SiteOption 'blogdescription')

    Write-Host '7. A request without a valid nonce is refused'
    $r = Submit-Form @{ title = "Forged $stamp" } 'apply' 'invalid'
    # WordPress refuses inside an already started admin page, so the status stays 200 and no run is shown.
    Assert-Equal 'no run happened' '' $r.Summary
    Assert-Equal 'title not changed' $new['title'] (Get-SiteOption 'blogname')

    Write-Host '8. Reading, Discussion, Media and Permalinks in one run'
    $more = @{ posts_per_page = '7'; default_comment_status = 'closed'; thread_comments = '0'; thumbnail_size_w = '200'
               blog_public = '0'; moderation_keys = "spam-one`nspam-two"; permalink_structure = '/%year%/%postname%/' }
    $r = Submit-Form $more 'apply'
    Assert-Equal 'summary is success' 'green' $r.Summary
    foreach ($option in $more.Keys) {
        Assert-Equal "$option stored on the site" $more[$option] (Get-SiteOption $option)
    }
    $postUrl = (& docker compose run --rm -T $siteCli wp post list --post_type=post --post_status=publish --posts_per_page=1 --field=url 2>$null) -join ''
    Assert-Equal 'a post URL follows the new permalink structure' $true ($postUrl -match '^http://site01\.test/\d{4}/[^/]+/$')
    Assert-Equal 'that post URL answers' '200' ((& curl.exe -s -o NUL -w '%{http_code}' $postUrl) -join '')

    Write-Host '9. Values outside what the site accepts are refused'
    $r = Submit-Form @{ posts_per_page = '0'; default_comment_status = 'maybe'; page_on_front = '999999'; permalink_structure = 'no-tag'; thumbnail_size_w = '150' } 'apply'
    Assert-Equal 'summary is rejection' 'red' $r.Summary
    foreach ($field in 'posts_per_page', 'default_comment_status', 'page_on_front', 'permalink_structure') {
        Assert-Equal "$field row is invalid" 'invalid' $r.Rows[$field]
    }
    Assert-Equal 'posts per page not changed' '7' (Get-SiteOption 'posts_per_page')
    Assert-Equal 'valid value in the same run not written' '200' (Get-SiteOption 'thumbnail_size_w')

    Write-Host '10. Three sites in one run'
    $r = Submit-Form @{ tagline = "All $stamp"; posts_per_page = '9' } 'apply' -Sites $allSites
    Assert-Equal 'summary is success' 'green' $r.Summary
    foreach ($child in $children) {
        Assert-Equal "site $($child.Id): tagline stored" "All $stamp" (Get-SiteOption 'blogdescription' $child.Cli)
        Assert-Equal "site $($child.Id): posts per page stored" '9' (Get-SiteOption 'posts_per_page' $child.Cli)
    }

    Write-Host '11. One site only: the other sites are left alone'
    $r = Submit-Form @{ title = "Only two $stamp" } 'apply' -Sites @(2)
    Assert-Equal 'summary is success' 'green' $r.Summary
    Assert-Equal 'site 2: title stored' "Only two $stamp" (Get-SiteOption 'blogname' 'wpcli-site02')
    Assert-Equal 'site 1: title untouched' $new['title'] (Get-SiteOption 'blogname' 'wpcli-site01')
    Assert-Equal 'site 3: title untouched' $sharedOriginal['3:blogname'] (Get-SiteOption 'blogname' 'wpcli-site03')
    $page = (& curl.exe -s -b $cookieJar $pageUrl) -join "`n"
    $titleCell = [regex]::Match($page, '<td data-current="title">([\s\S]*?)</td>').Groups[1].Value
    Assert-Equal 'titles differ, so each site is listed with its own' 3 ([regex]::Matches($titleCell, '<strong>').Count)
    Assert-Equal 'titles differ, so the new value is not prefilled' '' ([regex]::Match($page, 'name="value\[title\]" value="([^"]*)"').Groups[1].Value)
    Assert-Equal 'posts per page is the same everywhere, so it is prefilled' '9' ([regex]::Match($page, 'name="value\[posts_per_page\]" value="([^"]*)"').Groups[1].Value)

    Write-Host '12. One site offline: the others are changed, then only the failed one is retried'
    & docker compose stop wordpress03 2>$null | Out-Null
    $r = Submit-Form @{ tagline = "Partial $stamp" } 'apply' -Sites $allSites
    Assert-Equal 'summary is a partial success' 'yellow' $r.Summary
    Assert-Equal 'site 3 reported as failed' 'site_error' $r.SiteRows['3:site']
    Assert-Equal 'site 1 updated' 'updated' $r.SiteRows['1:tagline']
    Assert-Equal 'site 2 updated' 'updated' $r.SiteRows['2:tagline']
    Assert-Equal 'retry is offered for site 3 only' '3' $r.RetrySites
    Assert-Equal 'site 1: tagline stored' "Partial $stamp" (Get-SiteOption 'blogdescription' 'wpcli-site01')
    Assert-Equal 'site 2: tagline stored' "Partial $stamp" (Get-SiteOption 'blogdescription' 'wpcli-site02')
    & docker compose up -d --wait wordpress03 2>$null | Out-Null
    Assert-Equal 'site 3: tagline still the old one' "All $stamp" (Get-SiteOption 'blogdescription' 'wpcli-site03')
    $r = Submit-Form @{ tagline = "Partial $stamp" } 'apply' -Sites @(3)
    Assert-Equal 'retry succeeds' 'green' $r.Summary
    Assert-Equal 'site 3: tagline stored after retry' "Partial $stamp" (Get-SiteOption 'blogdescription' 'wpcli-site03')

    Write-Host '13. A value that one site does not accept blocks every site'
    # A page that exists on site02 only: its id is a valid homepage there and nowhere else.
    $pageId = ''
    foreach ($attempt in 1..5) {
        $pageId = (& docker compose run --rm -T wpcli-site02 wp post create --post_type=page --post_status=publish "--post_title=Only-on-site02-$stamp" --porcelain 2>$null) -join ''
        $createdPages += $pageId
        $elsewhere = @('wpcli-site01', 'wpcli-site03' | Where-Object { ((& docker compose run --rm -T $_ wp post get $pageId --field=post_type 2>$null) -join '') -eq 'page' })
        if ($elsewhere.Count -eq 0) { break }
    }
    $r = Submit-Form @{ page_on_front = $pageId; tagline = "Blocked $stamp" } 'apply' -Sites $allSites
    Assert-Equal 'summary is rejection' 'red' $r.Summary
    Assert-Equal 'site 1 rejects the page' 'invalid' $r.SiteRows['1:page_on_front']
    Assert-Equal 'site 2 would accept the page' 'ready' $r.SiteRows['2:page_on_front']
    Assert-Equal 'site 3 rejects the page' 'invalid' $r.SiteRows['3:page_on_front']
    foreach ($child in $children) {
        Assert-Equal "site $($child.Id): tagline not changed" "Partial $stamp" (Get-SiteOption 'blogdescription' $child.Cli)
    }
    Assert-Equal 'site 2: homepage not changed' '0' (Get-SiteOption 'page_on_front' 'wpcli-site02')
    $page = (& curl.exe -s -b $cookieJar $pageUrl) -join "`n"
    Assert-Equal 'the page lists the pages of each site when they differ' $true ($page -match 'The sites have different options')
}
finally {
    Write-Host 'Restoring the original settings of the sites'
    & docker compose up -d --wait 2>$null | Out-Null
    foreach ($createdPage in $createdPages) {
        if ($createdPage) { & docker compose run --rm -T wpcli-site02 wp post delete $createdPage --force 2>$null | Out-Null }
    }
    foreach ($child in $children | Where-Object { $_.Id -ne $siteId }) {
        foreach ($option in $sharedOptions) { Set-SiteOption $option $sharedOriginal["$($child.Id):$option"] $child.Cli }
    }
    foreach ($field in $options.Keys) { Set-SiteOption $options[$field] $original[$field] }
    foreach ($option in $moreOptions) { Set-SiteOption $option $original[$option] }
    & docker compose run --rm -T $siteCli wp rewrite flush --hard 2>$null | Out-Null
    Remove-Item $cookieJar -ErrorAction SilentlyContinue   # holds the session cookie
}

Write-Host ''
if ($script:failures -gt 0) {
    Write-Host "$($script:failures) check(s) FAILED"
    exit 1
}
Write-Host 'All checks passed'
