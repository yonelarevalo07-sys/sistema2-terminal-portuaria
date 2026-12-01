param([string]$Destino = (Join-Path (Split-Path $PSScriptRoot -Parent) '..\SISTEMA2_para_companero_2026-11-10.zip'))
$ErrorActionPreference = 'Stop'
$raiz = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$destinoCompleto = [IO.Path]::GetFullPath($Destino)
if ($destinoCompleto.StartsWith($raiz + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'El ZIP de salida debe quedar fuera de SISTEMA2.'
}
if (Test-Path -LiteralPath $destinoCompleto) { throw "Ya existe el ZIP: $destinoCompleto" }
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$excluidos = @('claves/', 'storage/', 'config/config.php', '.phpunit.result.cache', '.superpowers/', '.git/', 'node_modules/', 'tmp/', 'output/')
$archivos = @(Get-ChildItem -LiteralPath $raiz -Recurse -Force -File | Where-Object {
    $relativo = $_.FullName.Substring($raiz.Length + 1).Replace('\', '/')
    if ($_.Attributes -band [IO.FileAttributes]::ReparsePoint) { return $false }
    foreach ($patron in $excluidos) {
        if ($patron.EndsWith('/')) { if ($relativo.StartsWith($patron, [StringComparison]::OrdinalIgnoreCase)) { return $false } }
        elseif ($relativo.Equals($patron, [StringComparison]::OrdinalIgnoreCase)) { return $false }
    }
    return $true
})
$flujo = [IO.File]::Open($destinoCompleto, [IO.FileMode]::CreateNew)
try {
    $zip = [IO.Compression.ZipArchive]::new($flujo, [IO.Compression.ZipArchiveMode]::Create, $false)
    try {
        foreach ($carpeta in @('SISTEMA2/claves/', 'SISTEMA2/storage/', 'SISTEMA2/storage/logs/', 'SISTEMA2/storage/reportes/', 'SISTEMA2/storage/tickets/')) { [void]$zip.CreateEntry($carpeta) }
        foreach ($archivo in $archivos) {
            $relativo = $archivo.FullName.Substring($raiz.Length + 1).Replace('\', '/')
            [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $archivo.FullName, "SISTEMA2/$relativo", [IO.Compression.CompressionLevel]::Optimal)
        }
    } finally { $zip.Dispose() }
} finally { $flujo.Dispose() }
Write-Output "ZIP creado: $destinoCompleto"
Write-Output "Archivos: $($archivos.Count)"
Write-Output "Tamaño: $([Math]::Round((Get-Item -LiteralPath $destinoCompleto).Length / 1MB, 2)) MB"
