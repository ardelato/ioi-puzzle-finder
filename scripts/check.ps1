#requires -Version 7.0
<#
One command for the checks that need a modding PC: the test suite with asset integration, then a
full build of the package. Tool and input paths come from a settings file kept outside source
control (local.settings.json in the repository root by default), so the same file serves every
checkout on the machine:

    {
      "saveStatsDir": "D:\\Modding\\SaveStats",
      "gameDir": "D:\\SteamLibrary\\steamapps\\common\\Islands of Insight",
      "assetInputDir": "D:\\Modding\\ioi-puzzle-finder\\local-inputs",
      "phpPath": "D:\\Tools\\php\\php.exe",
      "uassetGuiPath": "D:\\Tools\\UAssetGUI_103.exe",
      "unrealPakPath": "D:\\Tools\\UnrealPak\\Engine\\Binaries\\Win64\\UnrealPak.exe",
      "testDataDir": "D:\\Modding\\ioi-test-data"
    }

Every key is required: a check that skipped the asset integration suites would still read as a
pass.
-Install copies the built package into the game's Paks folder, and refuses while the game runs.
#>
[CmdletBinding()]
param(
    [string]$SettingsPath,
    [switch]$Install
)
$ErrorActionPreference = 'Stop'
$repo = Split-Path $PSScriptRoot -Parent
if ([string]::IsNullOrWhiteSpace($SettingsPath)) { $SettingsPath = Join-Path $repo 'local.settings.json' }
if (-not (Test-Path -LiteralPath $SettingsPath -PathType Leaf)) {
    throw "Settings file not found: $SettingsPath. See the comment at the top of scripts/check.ps1."
}
$settings = Get-Content -Raw -LiteralPath $SettingsPath | ConvertFrom-Json
$settingsDir = Split-Path (Resolve-Path -LiteralPath $SettingsPath).Path -Parent
function Get-CheckSetting([string]$Name) {
    $value = $settings.PSObject.Properties[$Name]?.Value
    if ([string]::IsNullOrWhiteSpace($value)) {
        throw "$SettingsPath has no `"$Name`"."
    }
    # Relative paths are relative to the settings file, not to the checkout being checked.
    $path = [IO.Path]::GetFullPath($value, $settingsDir)
    if (-not (Test-Path -LiteralPath $path)) { throw "`"$Name`" in $SettingsPath does not exist: $path" }
    return $path
}
$php = Get-CheckSetting 'phpPath'
$assetGui = Get-CheckSetting 'uassetGuiPath'
$testData = Get-CheckSetting 'testDataDir'
$source = $null
if (Test-Path -LiteralPath (Join-Path $repo '.git')) {
    $source = (& git -C $repo rev-parse HEAD 2>$null)
    if ($LASTEXITCODE -eq 0 -and (& git -C $repo status --porcelain 2>$null)) { $source += ' with uncommitted changes' }
}
$results = [System.Collections.Generic.List[string]]::new()
$clock = [Diagnostics.Stopwatch]::StartNew()

& (Join-Path $PSScriptRoot 'test.ps1') -PhpPath $php -Integration -TestDataDir $testData -UAssetGuiPath $assetGui
$results.Add('Synthetic regressions: PASS')
$results.Add('Asset integration: PASS')

$gameDir = Get-CheckSetting 'gameDir'
$buildArguments = @{
    SaveStatsDir = Get-CheckSetting 'saveStatsDir'
    GameDir = $gameDir
    AssetInputDir = Get-CheckSetting 'assetInputDir'
    PhpPath = $php
    UAssetGuiPath = $assetGui
    UnrealPakPath = Get-CheckSetting 'unrealPakPath'
}
$buildOutput = @(& (Join-Path $repo 'build.ps1') @buildArguments)
$buildOutput | Write-Output
$pakLine = $buildOutput | Where-Object { "$_" -like 'Overlay package: *' } | Select-Object -Last 1
if (-not $pakLine) { throw 'The build did not report a package.' }
$pak = "$pakLine".Substring('Overlay package: '.Length)
$hash = (Get-FileHash -LiteralPath $pak -Algorithm SHA256).Hash
$results.Add("Package build: PASS ($pak, SHA256 $hash)")
if ($Install) {
    if (Get-Process -Name 'IslandsofInsight-Win64-Shipping' -ErrorAction SilentlyContinue) {
        throw 'Islands of Insight is running; close it before installing the package.'
    }
    $paks = Join-Path $gameDir 'IslandsofInsight\Content\Paks'
    # Two overlay packages would both load; the earlier filenames are in docs/BUILDING.md.
    $older = @('ZZ_SaveStatsMap_P.pak', 'ZZ_IOIPuzzleRadar_P.pak') | Where-Object { Test-Path -LiteralPath (Join-Path $paks $_) }
    if ($older) { throw "Move $($older -join ' and ') out of $paks before installing." }
    Copy-Item -LiteralPath $pak -Destination $paks -Force
    $results.Add("Installed: $(Join-Path $paks (Split-Path $pak -Leaf))")
}
Write-Output ''
Write-Output "Check finished in $([int]$clock.Elapsed.TotalSeconds) s:"
if ($source) { Write-Output "  Source: $source" }
$results | ForEach-Object { Write-Output "  $_" }
Write-Output '  In-game checks: NOT RUN (see docs/TESTING.md)'
