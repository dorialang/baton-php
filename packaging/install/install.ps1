# Installs the Doria toolchain (doriac, baton and doria-lsp) for the current
# user on Windows:
#
#   irm https://dorialang.org/install.ps1 | iex
#
# DORIA_HOME          Where to install. Default: %USERPROFILE%\.doria
# DORIA_DOWNLOAD_URL  Where to download from. Default: the canary release
# DORIA_NO_PATH=1     Leave the user's Path unchanged

& {
    $ErrorActionPreference = 'Stop'
    # Windows PowerShell redraws its progress bar for every block it downloads.
    $ProgressPreference = 'SilentlyContinue'
    [Net.ServicePointManager]::SecurityProtocol =
        [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

    $base = if ($env:DORIA_DOWNLOAD_URL) { $env:DORIA_DOWNLOAD_URL } else {
        'https://github.com/dorialang/baton-php/releases/download/canary'
    }
    $root = if ($env:DORIA_HOME) { $env:DORIA_HOME } else { Join-Path $env:USERPROFILE '.doria' }
    $root = [IO.Path]::GetFullPath($root).TrimEnd('\')

    $architecture = if ($env:PROCESSOR_ARCHITEW6432) { $env:PROCESSOR_ARCHITEW6432 } else { $env:PROCESSOR_ARCHITECTURE }
    if ($architecture -ne 'AMD64') {
        throw "There is no Doria toolchain for Windows on $architecture processors."
    }
    if ((Test-Path $root) -and -not (Test-Path (Join-Path $root 'toolchain.json')) -and (Get-ChildItem $root -Force | Select-Object -First 1)) {
        throw "$root already exists and is not a Doria toolchain. Move it, or set DORIA_HOME to another directory."
    }

    # A virus scanner can hold new or recently run programs open for a moment,
    # and Windows refuses to rename a directory while one of its files is open.
    function Move-Toolchain([string]$Source, [string]$Destination) {
        foreach ($attempt in 1..40) {
            try { [IO.Directory]::Move($Source, $Destination); return } catch {
                if ($attempt -eq 40) { throw }
                Start-Sleep -Milliseconds 500
            }
        }
    }

    # Beside the destination, so the finished toolchain moves into place at once.
    $stage = "$root.install.$([Guid]::NewGuid().ToString('N').Substring(0, 8))"
    New-Item -ItemType Directory -Force -Path $stage | Out-Null
    try {
        $sums = Join-Path $stage 'SHA256SUMS'
        Invoke-WebRequest -UseBasicParsing -Uri "$base/SHA256SUMS" -OutFile $sums
        $entry = Get-Content $sums | Where-Object { $_ -match '-windows-x86_64\.zip$' } | Select-Object -First 1
        if (-not $entry) { throw 'This release has no toolchain for Windows.' }
        $expected, $archive = $entry -split '\s+', 2

        Write-Host "Downloading $archive"
        $download = Join-Path $stage $archive
        Invoke-WebRequest -UseBasicParsing -Uri "$base/$archive" -OutFile $download
        if ((Get-FileHash -Algorithm SHA256 $download).Hash -ne $expected) {
            throw 'The download does not match its published checksum. A new build may be going out; run this installer again in a few minutes.'
        }

        $extracted = Join-Path $stage 'extracted'
        Expand-Archive -Path $download -DestinationPath $extracted
        $toolchain = (Get-ChildItem $extracted -Directory | Select-Object -First 1).FullName
        foreach ($program in 'doriac.exe', 'baton.cmd') {
            & (Join-Path $toolchain "bin\$program") --version | Out-Null
            if ($LASTEXITCODE -ne 0) { throw "The downloaded $program does not run on this system." }
        }

        $previous = Join-Path $stage 'previous'
        if (Test-Path $root) {
            try { Move-Toolchain $root $previous } catch {
                throw "Could not replace $root. Close any editor or terminal that is using Doria, then run this installer again."
            }
        }
        try { Move-Toolchain $toolchain $root } catch {
            if (Test-Path $previous) { Move-Toolchain $previous $root }
            throw
        }
    } finally {
        Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
    }

    $bin = Join-Path $root 'bin'
    Write-Host "Installed in $root"
    Write-Host "  $(& (Join-Path $bin 'doriac.exe') --version)"
    Write-Host "  $(& (Join-Path $bin 'baton.cmd') --version)"

    if ($env:DORIA_NO_PATH -ne '1') {
        # The registry keeps entries such as %USERPROFILE%\bin unexpanded.
        $key = [Microsoft.Win32.Registry]::CurrentUser.OpenSubKey('Environment', $true)
        try {
            $path = [string]$key.GetValue('Path', '', [Microsoft.Win32.RegistryValueOptions]::DoNotExpandEnvironmentNames)
            if (($path -split ';') -notcontains $bin) {
                $key.SetValue('Path', (@($bin) + @($path -split ';' | Where-Object { $_ }) -join ';'), [Microsoft.Win32.RegistryValueKind]::ExpandString)
                # Setting any variable this way tells running programs to reload.
                [Environment]::SetEnvironmentVariable('DORIA_INSTALLER', $null, 'User')
                Write-Host "Added $bin to your Path"
            }
        } finally {
            $key.Close()
        }
    }
    if (($env:Path -split ';') -notcontains $bin) { $env:Path = "$bin;$env:Path" }

    $vswhere = Join-Path ${env:ProgramFiles(x86)} 'Microsoft Visual Studio\Installer\vswhere.exe'
    $tools = if (Test-Path $vswhere) {
        & $vswhere -latest -products '*' -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath
    }
    if (-not $tools) {
        Write-Host ''
        Write-Host 'Doria links programs with the Visual Studio C++ Build Tools, which are not installed. Install them with:'
        Write-Host '  winget install Microsoft.VisualStudio.2022.BuildTools --override "--wait --passive --add Microsoft.VisualStudio.Workload.VCTools --includeRecommended"'
    }
    Write-Host ''
    Write-Host 'Doria is ready in this window and in every new terminal.'
}
