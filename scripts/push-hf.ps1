param(
    [Parameter(Mandatory = $true)]
    [string]$Space
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$headerFile = Join-Path $root 'docker\README.hf-header.yml'

if (-not (Test-Path $headerFile)) {
    Write-Error "Missing $headerFile"
    exit 1
}

$spaceUrl = if ($Space -match '^https?://') {
    $Space.TrimEnd('/')
} else {
    "https://huggingface.co/spaces/$($Space.Trim('/'))"
}

$tempBranch = "hf-deploy-tmp-$([guid]::NewGuid().ToString('N').Substring(0, 8))"
$worktreeDir = Join-Path ([System.IO.Path]::GetTempPath()) $tempBranch

Push-Location $root
try {
    $dirty = git status --porcelain --untracked-files=no
    if ($dirty) {
        Write-Warning "Working tree has uncommitted tracked changes; pushing current HEAD commit only (uncommitted changes are not included)."
    }

    git worktree add --detach $worktreeDir HEAD | Out-Null

    Push-Location $worktreeDir
    try {
        # Create a single orphan commit with zero old git history so HF Hub never rejects historical binary blobs
        git checkout --orphan $tempBranch | Out-Null

        # Remove tracked binary files not needed in Docker runtime (HF rejects raw binaries without Xet/LFS)
        $binaryFiles = @(
            'docs/images/beranda.png',
            'docs/images/dasbor-guru.png',
            'docs/images/ruang-belajar.png',
            'public/favicon.ico'
        )
        foreach ($relPath in $binaryFiles) {
            $fullPath = Join-Path $worktreeDir ($relPath -replace '/', '\')
            if (Test-Path $fullPath) {
                Remove-Item -Force $fullPath
            }
        }

        $header = (Get-Content -Raw -Encoding UTF8 $headerFile).TrimEnd() + "`n`n"
        $readmePath = Join-Path $worktreeDir 'README.md'
        $readmeBody = Get-Content -Raw -Encoding UTF8 $readmePath
        if ($readmeBody -notmatch '^\s*---\r?\n') {
            $readmeBody = $header + $readmeBody
        }
        $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
        $normalized = ($readmeBody -replace "`r`n", "`n")
        [System.IO.File]::WriteAllText($readmePath, $normalized, $utf8NoBom)

        git add -A
        git commit -m "Deploy Clarvo to Hugging Face Spaces" | Out-Null

        Write-Host "Pushing clean single-commit snapshot to $spaceUrl (branch main)..." -ForegroundColor Cyan
        git -c http.sslBackend=openssl push --force $spaceUrl HEAD:refs/heads/main
        if ($LASTEXITCODE -ne 0) {
            exit $LASTEXITCODE
        }
    } finally {
        Pop-Location
    }

    Write-Host "Push ke Hugging Face Space selesai! Space akan mulai build Docker otomatis." -ForegroundColor Green
} finally {
    Pop-Location
    if (Test-Path $worktreeDir) {
        git worktree remove --force $worktreeDir 2>$null
        if (Test-Path $worktreeDir) {
            Remove-Item -Recurse -Force $worktreeDir
        }
    }
    git worktree prune 2>$null
    git branch -D $tempBranch 2>$null | Out-Null
}
