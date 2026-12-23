# Installs a packaged toolchain the way a user does and exercises it.
#
# Usage: smoke.ps1 <directory-with-archives-and-SHA256SUMS> <python>
#
# This changes the current user's Path. Run it on a disposable machine.

param([Parameter(Mandatory)][string]$Packages, [Parameter(Mandatory)][string]$Python)

$ErrorActionPreference = 'Stop'
$installer = Join-Path $PSScriptRoot '..\install\install.ps1'
$sandbox = Join-Path ([IO.Path]::GetTempPath()) "doria smoke $([Guid]::NewGuid().ToString('N').Substring(0, 8))"
New-Item -ItemType Directory $sandbox, "$sandbox\decoy" | Out-Null
Set-Content "$sandbox\decoy\doriac.cmd" "@echo the wrong doriac ran 1>&2`r`n@exit /b 99"

function Invoke-Checked([string]$Program, [string[]]$Arguments) {
    Write-Host "> $Program $Arguments"
    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) { throw "$Program $Arguments exited with $LASTEXITCODE" }
}

$server = Start-Process $Python -ArgumentList '-m', 'http.server', '8765', '--bind', '127.0.0.1', '--directory', "`"$Packages`"" -PassThru -WindowStyle Hidden
try {
    foreach ($attempt in 1..20) {
        try { Invoke-WebRequest -UseBasicParsing 'http://127.0.0.1:8765/SHA256SUMS' | Out-Null; break } catch {
            if ($attempt -eq 20) { throw }
            Start-Sleep -Milliseconds 500
        }
    }
    $env:DORIA_DOWNLOAD_URL = 'http://127.0.0.1:8765'
    $env:DORIA_HOME = "$sandbox\installed $([char]0x3A9)"
    $env:Path = "$sandbox\decoy;$env:SystemRoot\System32;$env:SystemRoot;$env:SystemRoot\System32\WindowsPowerShell\v1.0"

    # Runs the text of the script in this session, as `irm ... | iex` does.
    Get-Content -Raw -Encoding UTF8 $installer | Invoke-Expression
    $bin = "$env:DORIA_HOME\bin"
    if ((Get-Command doriac).Source -ne "$bin\doriac.exe") { throw 'the installed doriac is not first on Path' }
    $user = [Environment]::GetEnvironmentVariable('Path', 'User') -split ';'
    if (@($user | Where-Object { $_ -eq $bin }).Count -ne 1) { throw 'the user Path does not contain the toolchain once' }

    Set-Location $sandbox
    Invoke-Checked doriac @('--version')
    Invoke-Checked baton @('--version')
    Invoke-Checked doria-lsp @('--version')
    Invoke-Checked baton @('doctor')
    Invoke-Checked baton @('new', 'hello-doria')
    Set-Location hello-doria
    Invoke-Checked baton @('check')
    $output = Invoke-Checked baton @('run')
    Write-Host $output
    if ("$output" -notmatch 'Hello') { throw 'baton run did not run the new project' }
    Invoke-Checked baton @('build', '--release')
    Invoke-Checked baton @('run', '--release')

    # Installing again replaces the toolchain and leaves one Path entry.
    Set-Location $sandbox
    Get-Content -Raw -Encoding UTF8 $installer | Invoke-Expression
    $user = [Environment]::GetEnvironmentVariable('Path', 'User') -split ';'
    if (@($user | Where-Object { $_ -eq $bin }).Count -ne 1) { throw 'the Path entry was added twice' }
    if (Get-ChildItem $sandbox -Filter '*.install.*') { throw 'the installer left its staging directory' }

    # The toolchain works from wherever it is moved.
    Move-Item $env:DORIA_HOME "$sandbox\moved toolchain"
    Invoke-Checked "$sandbox\moved toolchain\bin\baton.cmd" @('doctor')

    # A directory that is not a toolchain is never replaced.
    New-Item -ItemType Directory $env:DORIA_HOME | Out-Null
    Set-Content "$env:DORIA_HOME\notes" 'keep'
    $refused = $false
    try { Get-Content -Raw -Encoding UTF8 $installer | Invoke-Expression } catch { $refused = $true }
    if (-not $refused -or (Get-Content "$env:DORIA_HOME\notes") -ne 'keep') {
        throw 'the installer replaced a directory it does not own'
    }
    Write-Host 'smoke: passed'
} finally {
    Stop-Process -Id $server.Id -ErrorAction SilentlyContinue
}
