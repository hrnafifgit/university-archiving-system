$ErrorActionPreference = 'Stop'

$thesisDir = Split-Path -Parent $MyInvocation.MyCommand.Path
$docsDir   = Split-Path -Parent $thesisDir
$outFile   = Join-Path $docsDir 'uas_system_documentation.html'

function Extract-ThesisBody([string]$path, [string]$baseDir) {
    $raw = Get-Content $path -Raw -Encoding UTF8
    if ($raw -match '(?s)<!--\s*THESIS_START\s*-->(.*?)<!--\s*THESIS_END\s*-->') {
        $raw = $Matches[1].Trim()
    }
    # Inline external SVG diagrams referenced via <img src="erd_*.svg" ...>
    $raw = [regex]::Replace($raw, '<img\s+src="([^"]+\.svg)"[^>]*>', {
        param($m)
        $svgPath = Join-Path $baseDir $m.Groups[1].Value
        if (Test-Path $svgPath) {
            return (Get-Content $svgPath -Raw -Encoding UTF8)
        }
        return $m.Value
    })
    return $raw
}

$css = Get-Content (Join-Path $thesisDir 'styles.css') -Raw -Encoding UTF8
$frontMatter = Extract-ThesisBody (Join-Path $thesisDir 'front_matter.html') $thesisDir

$chaptersHtml = ''
$navChapters  = @('<a href="#toc">الفهارس</a>')

foreach ($i in 1..6) {
    $chPath = Join-Path $thesisDir ("chapter{0}.html" -f $i)
    if (Test-Path $chPath) {
        $chaptersHtml += "`n" + (Extract-ThesisBody $chPath $thesisDir)
        $navChapters += "<a href=`"#ch$i`">الفصل $i</a>"
    }
}

$refsPath = Join-Path $thesisDir 'references.html'
if (Test-Path $refsPath) {
    $chaptersHtml += "`n" + (Extract-ThesisBody $refsPath $thesisDir)
    $navChapters += '<a href="#refs">المراجع</a>'
}

$navHtml = $navChapters -join "`n    "

$fullHtml = @"
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>وثيقة التخرج — نظام الأرشيف الجامعي (UAS)</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=Cairo:wght@400;600;700;800&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
$css
</style>
</head>
<body>

<div class="toolbar">
  <span class="brand">وثيقة مشروع التخرج — نظام الأرشيف الجامعي (UAS)</span>
  <div class="nav-links">
    $navHtml
  </div>
  <button type="button" onclick="window.print()">طباعة / حفظ كملف PDF</button>
</div>

<div class="doc-container">
$frontMatter
$chaptersHtml
</div>
</body>
</html>
"@

[System.IO.File]::WriteAllText($outFile, $fullHtml, (New-Object System.Text.UTF8Encoding $false))
Write-Host "Built: $outFile ($([Math]::Round((Get-Item $outFile).Length / 1KB, 1)) KB)"
