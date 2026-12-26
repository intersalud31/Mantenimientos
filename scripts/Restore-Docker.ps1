param([Parameter(Mandatory=$true)][string]$Bundle,[string]$Project='')
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Docker-Tools.ps1')
$docker=Get-ProjectDocker
$root=Split-Path $PSScriptRoot
$Bundle=(Resolve-Path -LiteralPath $Bundle).Path
$hashes=Get-Content -LiteralPath (Join-Path $Bundle 'hashes.json') -Raw|ConvertFrom-Json
$hasSgi = $null -ne $hashes.'sgi-evidence.tar.gz'
if(!$hasSgi){Write-Warning 'Respaldo anterior: no contiene las constancias privadas SGI; no acredita su recuperacion.'}
$files=@('database.sql','evidence.tar.gz','inventory.json','missing-evidence.json')
if($hasSgi){$files+= 'sgi-evidence.tar.gz'}
foreach($file in $files){
    if((Get-FileHash -LiteralPath (Join-Path $Bundle $file) -Algorithm SHA256).Hash -ne $hashes.$file){throw "Integridad incorrecta: $file"}
}
$sql=[IO.File]::ReadAllText((Join-Path $Bundle 'database.sql'))
if($sql -match '(?im)^\s*(USE\s|CREATE\s+DATABASE|DROP\s+DATABASE|GRANT\s|CREATE\s+USER|SET\s+GLOBAL|SOURCE\s)' -or $sql -match '(?i)DEFINER\s*=|INTO\s+OUTFILE|LOAD\s+DATA') {throw 'SQL con operaciones adicionales: requiere revision manual en aislamiento.'}
$db=Get-ProjectContainer db $Project
$app=Get-ProjectContainer app $Project
$token=[guid]::NewGuid().ToString('N')
try {
& $docker exec $app test -f /var/www/html/vendor/autoload.php
if($LASTEXITCODE -ne 0){throw 'La aplicacion destino no ha terminado de iniciar; no se importo la base.'}
& $docker cp (Join-Path $Bundle 'evidence.tar.gz') "${app}:/tmp/evidence-$token.tar.gz"
if($LASTEXITCODE -ne 0){throw 'Fallo la copia de evidencias.'}
$members=@(& $docker exec $app tar -tzf "/tmp/evidence-$token.tar.gz")
if($LASTEXITCODE -ne 0){throw 'Archivo documental invalido.'}
foreach($member in $members){
    if($member -match '(^[/\\]|^[A-Za-z]:|(^|[/\\])\.\.([/\\]|$))'){throw 'Ruta insegura en archivo documental.'}
}
$types=@(& $docker exec $app tar -tvzf "/tmp/evidence-$token.tar.gz")
if($LASTEXITCODE -ne 0 -or @($types|Where-Object{$_ -match '^[lh]'}).Count){throw 'No se admiten enlaces en el respaldo documental.'}
if($hasSgi){
    & $docker cp (Join-Path $Bundle 'sgi-evidence.tar.gz') "${app}:/tmp/sgi-evidence-$token.tar.gz"
    if($LASTEXITCODE -ne 0){throw 'Fallo la copia de evidencias SGI.'}
    $members=@(& $docker exec $app tar -tzf "/tmp/sgi-evidence-$token.tar.gz")
    if($LASTEXITCODE -ne 0){throw 'Archivo SGI invalido.'}
    foreach($member in $members){
        if($member -notmatch '^sgi(/|$)' -or $member -match '(^[/\\]|^[A-Za-z]:|(^|[/\\])\.\.([/\\]|$))'){throw 'Ruta insegura en archivo SGI.'}
    }
    $types=@(& $docker exec $app tar -tvzf "/tmp/sgi-evidence-$token.tar.gz")
    if($LASTEXITCODE -ne 0 -or @($types|Where-Object{$_ -notmatch '^[-d]'}).Count){throw 'El archivo SGI solo admite archivos y directorios.'}
}
& $docker cp (Join-Path $root 'docker\restore.sh') "${db}:/tmp/restore-$token.sh"
if($LASTEXITCODE -ne 0){throw 'No se pudo preparar la restauracion.'}
# Import from a copied binary file: PowerShell never decodes/re-encodes SQL payload.
& $docker cp (Join-Path $Bundle 'database.sql') "${db}:/tmp/restore-$token.sql"
if($LASTEXITCODE -ne 0){throw 'Fallo la copia SQL.'}
& $docker exec $db sh -c "sh /tmp/restore-$token.sh < /tmp/restore-$token.sql"
if($LASTEXITCODE -ne 0){throw 'Importacion rechazada o fallida. No reintentar sobre una base parcial; usar otro proyecto vacio.'}
# Do not replace any existing evidence; tar refuses collisions.
& $docker exec $app tar --keep-old-files -xzf "/tmp/evidence-$token.tar.gz" -C /var/www/html/storage/app/public
if($LASTEXITCODE -ne 0){throw 'No se reemplazan archivos existentes. Revisar restauracion documental.'}
if($hasSgi){
    & $docker exec $app tar --keep-old-files -xzf "/tmp/sgi-evidence-$token.tar.gz" -C /var/www/html/storage/app
    if($LASTEXITCODE -ne 0){throw 'No se reemplazan evidencias SGI existentes. Revisar restauracion documental.'}
}
& $docker cp (Join-Path $root 'scripts\inventory.php') "${app}:/tmp/inventory-$token.php"
if($LASTEXITCODE -ne 0){throw 'No se pudo preparar el inventario de restauracion.'}
$actual=& $docker exec $app php "/tmp/inventory-$token.php" active
if($LASTEXITCODE -ne 0){throw 'No se pudo validar la restauracion.'}
$expected=Get-Content -LiteralPath (Join-Path $Bundle 'inventory.json') -Raw|ConvertFrom-Json
$restored=($actual -join "`n")|ConvertFrom-Json
foreach($table in $expected.tables.PSObject.Properties){
    $other=$restored.tables.($table.Name)
    if(!$other -or $other.rows -ne $table.Value.rows -or $other.sha256 -ne $table.Value.sha256){throw "Diferencia en tabla $($table.Name)"}
}
if(@($expected.tables.PSObject.Properties).Count -ne @($restored.tables.PSObject.Properties).Count){throw 'Diferencia de esquema.'}
if($expected.evidence.missing -ne $restored.evidence.missing -or $expected.evidence.available -ne $restored.evidence.available){throw 'Diferencia en disponibilidad documental.'}
if($hasSgi -and (!$expected.sgi_evidence -or $expected.sgi_evidence.referenced -ne $restored.sgi_evidence.referenced -or $expected.sgi_evidence.missing -ne $restored.sgi_evidence.missing -or $expected.sgi_evidence.sha256 -ne $restored.sgi_evidence.sha256)){throw 'Diferencia en evidencias SGI.'}
if($hasSgi){
    Write-Output ('Recuperacion verificada; evidencias TI pendientes: '+$restored.evidence.missing+'; evidencias SGI pendientes: '+$restored.sgi_evidence.missing)
}else{
    Write-Output ('Recuperacion TI verificada; evidencias TI pendientes: '+$restored.evidence.missing+'. La recuperacion de evidencias SGI no esta verificada.')
}
} finally {
    & $docker exec $app rm -f -- "/tmp/sgi-evidence-$token.tar.gz" "/tmp/evidence-$token.tar.gz" "/tmp/inventory-$token.php"
    if($LASTEXITCODE -ne 0){Write-Warning 'No se pudieron limpiar los archivos temporales de restauracion en la aplicacion.'}
    & $docker exec $db rm -f -- "/tmp/restore-$token.sh" "/tmp/restore-$token.sql"
    if($LASTEXITCODE -ne 0){Write-Warning 'No se pudieron limpiar los archivos temporales de restauracion en la base.'}
}
