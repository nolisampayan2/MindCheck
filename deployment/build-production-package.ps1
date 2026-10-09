[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$OutputDirectory
)

$ErrorActionPreference = 'Stop'

$repositoryRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$outputParent = Split-Path -Parent $OutputDirectory
if ([string]::IsNullOrWhiteSpace($outputParent)) {
    $outputParent = (Get-Location).Path
}
$resolvedParent = (Resolve-Path -LiteralPath $outputParent).Path
$resolvedOutput = Join-Path $resolvedParent (Split-Path -Leaf $OutputDirectory)

$repositoryPrefix = $repositoryRoot.TrimEnd('\', '/') + [IO.Path]::DirectorySeparatorChar
if (($resolvedOutput -eq $repositoryRoot) -or
    $resolvedOutput.StartsWith($repositoryPrefix, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'The production package must be built outside the repository.'
}
if (Test-Path -LiteralPath $resolvedOutput) {
    throw 'The output directory already exists; choose a new disposable destination.'
}

$publicRoot = Join-Path $resolvedOutput 'public_html'
$operatorRoot = Join-Path $resolvedOutput 'operator'
New-Item -ItemType Directory -Path $publicRoot, $operatorRoot | Out-Null

$candidateFiles = @(
    & git -C $repositoryRoot ls-files --cached --others --exclude-standard
)
if ($LASTEXITCODE -ne 0) {
    throw 'Could not enumerate repository files.'
}

function Test-PublicRuntimePath([string]$relativePath) {
    $path = $relativePath.Replace('\', '/')
    if ($path -in @('.htaccess', 'index.php', 'privacy.php', 'terms.php', 'database/connection.php')) {
        return $true
    }
    if ($path -in @(
        'assets/uploads/.htaccess',
        'private-config/.htaccess',
        'private-media/.htaccess',
        'private-media/avatars/.htaccess',
        'private-media/drawings/.htaccess'
    )) {
        return $true
    }
    foreach ($prefix in @('admin/', 'auth/', 'guidance/', 'includes/', 'student/')) {
        if ($path.StartsWith($prefix, [StringComparison]::Ordinal)) {
            return $true
        }
    }
    if ($path.StartsWith('assets/', [StringComparison]::Ordinal) -and
        (-not $path.StartsWith('assets/uploads/', [StringComparison]::Ordinal))) {
        return $true
    }
    return $false
}

$publicFiles = @($candidateFiles | Where-Object { Test-PublicRuntimePath $_ } | Sort-Object -Unique)
foreach ($relativePath in $publicFiles) {
    $source = Join-Path $repositoryRoot $relativePath
    if (-not (Test-Path -LiteralPath $source -PathType Leaf)) {
        throw "Allowlisted source file is missing: $relativePath"
    }
    $destination = Join-Path $publicRoot $relativePath
    $destinationDirectory = Split-Path -Parent $destination
    New-Item -ItemType Directory -Path $destinationDirectory -Force | Out-Null
    Copy-Item -LiteralPath $source -Destination $destination
}

$operatorFiles = [ordered]@{
    'database/mindcheck_consolidated_baseline.sql' = 'mindcheck_consolidated_baseline.sql'
    'database/migrations/20261009_create_policy_acceptances.up.sql' = '20261009_create_policy_acceptances.up.sql'
    'deployment/production-config.template.php' = 'production-config.template.php'
    'deployment/README.md' = 'DEPLOYMENT.md'
}
foreach ($entry in $operatorFiles.GetEnumerator()) {
    Copy-Item -LiteralPath (Join-Path $repositoryRoot $entry.Key) -Destination (Join-Path $operatorRoot $entry.Value)
}

$manifestLines = @(
    '# MindCheck production package manifest',
    '# Upload only the contents of public_html to the website document root.',
    '',
    '[public_html]'
) + ($publicFiles | ForEach-Object { $_.Replace('\', '/') }) + @(
    '',
    '[operator]'
) + ($operatorFiles.Values | Sort-Object)
[IO.File]::WriteAllLines(
    (Join-Path $resolvedOutput 'PACKAGE-MANIFEST.txt'),
    $manifestLines,
    [Text.UTF8Encoding]::new($false)
)

Write-Output "MindCheck package created: $resolvedOutput"
Write-Output "Public files: $($publicFiles.Count)"
Write-Output 'Upload public_html contents only; keep operator material private.'
