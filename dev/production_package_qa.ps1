[CmdletBinding()]
param(
    [string]$PhpExecutable = 'php'
)

$ErrorActionPreference = 'Stop'
$repositoryRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$builder = Join-Path $repositoryRoot 'deployment/build-production-package.ps1'
$temporaryRoot = Join-Path ([IO.Path]::GetTempPath()) ('mindcheck-package-qa-' + [guid]::NewGuid().ToString('N'))
$artifactRoot = Join-Path $temporaryRoot 'release'

function Assert-Condition([bool]$Condition, [string]$Message) {
    if (!$Condition) {
        throw $Message
    }
}

try {
    New-Item -ItemType Directory -Path $temporaryRoot | Out-Null
    & $builder -OutputDirectory $artifactRoot
    if ($LASTEXITCODE -ne 0) {
        throw 'Production package builder failed.'
    }

    $publicRoot = Join-Path $artifactRoot 'public_html'
    $operatorRoot = Join-Path $artifactRoot 'operator'
    $requiredFiles = @(
        '.htaccess',
        'index.php',
        'database/connection.php',
        'assets/uploads/.htaccess',
        'private-config/.htaccess',
        'private-media/.htaccess',
        'private-media/avatars/.htaccess',
        'private-media/drawings/.htaccess'
    )
    foreach ($relativePath in $requiredFiles) {
        Assert-Condition (Test-Path -LiteralPath (Join-Path $publicRoot $relativePath) -PathType Leaf) "Missing required public file: $relativePath"
    }
    foreach ($directory in @('admin', 'auth', 'assets', 'guidance', 'includes', 'student')) {
        Assert-Condition (Test-Path -LiteralPath (Join-Path $publicRoot $directory) -PathType Container) "Missing runtime directory: $directory"
    }

    $publicFiles = @(Get-ChildItem -LiteralPath $publicRoot -File -Recurse -Force)
    $forbidden = @($publicFiles | Where-Object {
        $relative = $_.FullName.Substring($publicRoot.Length + 1).Replace('\', '/')
        ($relative -match '(^|/)(dev|docs|\.git|migrations)(/|$)') -or
        ($relative -eq 'private-config/config.php') -or
        ($relative -eq 'database/README.md') -or
        ($relative -eq 'database/baseline.sql') -or
        ($relative -eq 'database/mindcheck_consolidated_baseline.sql') -or
        ($_.Extension -in @('.sql', '.log', '.bak', '.tmp'))
    })
    Assert-Condition ($forbidden.Count -eq 0) 'Forbidden development, SQL, log, or private-config content entered public_html.'

    Assert-Condition (Test-Path -LiteralPath (Join-Path $operatorRoot 'mindcheck_consolidated_baseline.sql') -PathType Leaf) 'Private baseline is missing from operator material.'
    Assert-Condition (!(Test-Path -LiteralPath (Join-Path $publicRoot 'mindcheck_consolidated_baseline.sql'))) 'Private baseline entered public_html.'

    $policyMigrationName = '20261009_create_policy_acceptances.up.sql'
    Assert-Condition (Test-Path -LiteralPath (Join-Path $operatorRoot $policyMigrationName) -PathType Leaf) 'Policy-acceptance migration is missing from operator material.'
    $publicPolicyMigrations = @(Get-ChildItem -LiteralPath $publicRoot -File -Recurse -Force | Where-Object Name -eq $policyMigrationName)
    Assert-Condition ($publicPolicyMigrations.Count -eq 0) 'Policy-acceptance migration entered public_html.'
    $publicSqlFiles = @($publicFiles | Where-Object Extension -eq '.sql')
    Assert-Condition ($publicSqlFiles.Count -eq 0) 'SQL content entered public_html.'

    $manifestPath = Join-Path $artifactRoot 'PACKAGE-MANIFEST.txt'
    Assert-Condition (Test-Path -LiteralPath $manifestPath -PathType Leaf) 'Package manifest is missing.'
    $manifestLines = @(Get-Content -LiteralPath $manifestPath)
    $operatorHeaderIndex = [Array]::IndexOf($manifestLines, '[operator]')
    Assert-Condition ($operatorHeaderIndex -ge 0) 'Package manifest is missing its operator section.'
    $operatorManifestEntries = @($manifestLines | Select-Object -Skip ($operatorHeaderIndex + 1) | Where-Object { $_ -ne '' })
    Assert-Condition ($operatorManifestEntries -contains $policyMigrationName) 'Package manifest does not list the policy-acceptance migration under operator material.'

    $secretPatterns = [ordered]@{
        'private-key' = 'BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY'
        'resend-key' = '(?<![A-Za-z0-9_])re_[A-Za-z0-9_-]{20,}'
        'groq-key' = '(?<![A-Za-z0-9_])gsk_[A-Za-z0-9_-]{20,}'
        'aws-key' = '(?<![A-Z0-9])AKIA[A-Z0-9]{16}(?![A-Z0-9])'
        'literal-secret-field' = '(?i)["''](?:password|secret|token|api[_-]?key)["'']\s*(?:=>|:)\s*["''][^"'']{12,}["'']'
    }
    $suspicious = @()
    foreach ($file in $publicFiles) {
        if ($file.Extension -notin @('.php', '.js', '.css', '.json', '.htaccess', '')) {
            continue
        }
        $contents = [IO.File]::ReadAllText($file.FullName)
        foreach ($entry in $secretPatterns.GetEnumerator()) {
            if ([regex]::IsMatch($contents, $entry.Value)) {
                $relative = $file.FullName.Substring($publicRoot.Length + 1).Replace('\', '/')
                $suspicious += "$relative [$($entry.Key)]"
            }
        }
    }
    if ($suspicious.Count -ne 0) {
        throw ('Suspicious credential-shaped content: ' + ($suspicious -join ', '))
    }

    $phpCommand = Get-Command $PhpExecutable -ErrorAction SilentlyContinue
    Assert-Condition ($null -ne $phpCommand) 'Local PHP runtime is unavailable; pass -PhpExecutable.'
    $php = $phpCommand.Source
    foreach ($file in @($publicFiles | Where-Object Extension -eq '.php')) {
        $lintOutput = & $php -l $file.FullName 2>&1
        Assert-Condition ($LASTEXITCODE -eq 0) "Packaged PHP lint failed: $($file.FullName)"
    }

    $smokeConfig = Join-Path $temporaryRoot 'smoke-config.php'
    [IO.File]::WriteAllText(
        $smokeConfig,
        "<?php return ['MINDCHECK_APP_ENV'=>'production','MINDCHECK_DB_HOST'=>'127.0.0.1','MINDCHECK_DB_NAME'=>'mindcheck_package_smoke_missing','MINDCHECK_DB_USER'=>'mindcheck_package_smoke','MINDCHECK_DB_PASSWORD'=>'not-a-real-secret'];",
        [Text.UTF8Encoding]::new($false)
    )
    $env:MINDCHECK_PRIVATE_CONFIG_PATH = $smokeConfig
    foreach ($route in @('index.php', 'auth/login.php', 'admin/login.php')) {
        $previousErrorPreference = $ErrorActionPreference
        $ErrorActionPreference = 'SilentlyContinue'
        $routeOutput = & $php -d display_errors=0 -d log_errors=0 (Join-Path $publicRoot $route) 2>$null
        $ErrorActionPreference = $previousErrorPreference
        Assert-Condition ($routeOutput -eq 'MindCheck is temporarily unavailable.') "Packaged route did not fail safely: $route"
    }
    Remove-Item Env:MINDCHECK_PRIVATE_CONFIG_PATH -ErrorAction SilentlyContinue

    Write-Output 'required_contents=PASS'
    Write-Output 'forbidden_contents=PASS'
    Write-Output 'credential_shape_scan=PASS'
    Write-Output 'packaged_php_lint=PASS'
    Write-Output 'production_layout_routes=PASS'
    Write-Output 'operator_separation=PASS'
} finally {
    Remove-Item Env:MINDCHECK_PRIVATE_CONFIG_PATH -ErrorAction SilentlyContinue
    if (Test-Path -LiteralPath $temporaryRoot) {
        $resolvedTemp = (Resolve-Path -LiteralPath $temporaryRoot).Path
        $systemTemp = (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).Path.TrimEnd('\', '/')
        Assert-Condition ($resolvedTemp.StartsWith($systemTemp + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) 'Refusing unsafe QA cleanup.'
        Remove-Item -LiteralPath $resolvedTemp -Recurse -Force
    }
}
