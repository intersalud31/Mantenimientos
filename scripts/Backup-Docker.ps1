param([Parameter(Mandatory=$true)][string]$Destination,[string]$Project='')
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Docker-Tools.ps1')
$docker=Get-ProjectDocker
$root=Split-Path $PSScriptRoot
if(Test-Path -LiteralPath $Destination){throw 'El destino debe ser una carpeta nueva; no se sobrescriben respaldos.'}
New-Item -ItemType Directory -Path $Destination|Out-Null
$Destination=(Resolve-Path -LiteralPath $Destination).Path
$db=Get-ProjectContainer db $Project
$app=Get-ProjectContainer app $Project
$token=[guid]::NewGuid().ToString('N')
try {
& $docker cp (Join-Path $root 'docker\backup.sh') "${db}:/tmp/backup-$token.sh"
if($LASTEXITCODE -ne 0){throw 'No se pudo preparar el respaldo.'}
& $docker exec $db sh "/tmp/backup-$token.sh" "/tmp/backup-$token.sql"
if($LASTEXITCODE -ne 0){throw 'Fallo el respaldo SQL.'}
& $docker cp "${db}:/tmp/backup-$token.sql" (Join-Path $Destination 'database.sql')
if($LASTEXITCODE -ne 0){throw 'Fallo la copia SQL.'}
& $docker exec $app tar -czf "/tmp/evidence-$token.tar.gz" -C /var/www/html/storage/app/public .
if($LASTEXITCODE -ne 0){throw 'Fallo el respaldo documental.'}
& $docker cp "${app}:/tmp/evidence-$token.tar.gz" (Join-Path $Destination 'evidence.tar.gz')
if($LASTEXITCODE -ne 0){throw 'Fallo la copia documental.'}
& $docker exec $app sh -c "if [ -d /var/www/html/storage/app/sgi ]; then tar -czf /tmp/sgi-evidence-$token.tar.gz -C /var/www/html/storage/app sgi; else tar -czf /tmp/sgi-evidence-$token.tar.gz --files-from /dev/null; fi"
if($LASTEXITCODE -ne 0){throw 'Fallo el respaldo documental SGI.'}
& $docker cp "${app}:/tmp/sgi-evidence-$token.tar.gz" (Join-Path $Destination 'sgi-evidence.tar.gz')
if($LASTEXITCODE -ne 0){throw 'Fallo la copia documental SGI.'}
$sgiTypes=@(& $docker exec $app tar -tvzf "/tmp/sgi-evidence-$token.tar.gz")
if($LASTEXITCODE -ne 0 -or @($sgiTypes|Where-Object{$_ -notmatch '^[-d]'}).Count){throw 'El respaldo SGI contiene enlaces o tipos no admitidos.'}
& $docker cp (Join-Path $root 'scripts\inventory.php') "${app}:/tmp/inventory-$token.php"
if($LASTEXITCODE -ne 0){throw 'No se pudo preparar el inventario.'}
$inventory=& $docker exec $app php "/tmp/inventory-$token.php" active
if($LASTEXITCODE -ne 0){throw 'Fallo el inventario de lectura.'}
[IO.File]::WriteAllText((Join-Path $Destination 'inventory.json'),($inventory -join "`n"),(New-Object System.Text.UTF8Encoding($false)))
& $docker exec $app mkdir "/tmp/sgi-check-$token"
if($LASTEXITCODE -ne 0){throw 'No se pudo preparar la verificacion SGI.'}
& $docker exec $app tar -xzf "/tmp/sgi-evidence-$token.tar.gz" -C "/tmp/sgi-check-$token"
if($LASTEXITCODE -ne 0){throw 'No se pudo verificar el archivo SGI.'}
$archived=& $docker exec -e "SGI_EVIDENCE_ROOT=/tmp/sgi-check-$token" $app php "/tmp/inventory-$token.php" active
if($LASTEXITCODE -ne 0){throw 'Fallo la verificacion de evidencias SGI.'}
$liveInventory=($inventory -join "`n")|ConvertFrom-Json
$archivedInventory=($archived -join "`n")|ConvertFrom-Json
if(!$liveInventory.sgi_evidence -or $liveInventory.sgi_evidence.sha256 -ne $archivedInventory.sgi_evidence.sha256){throw 'Las constancias SGI del respaldo no corresponden al inventario; reintentar sin escrituras concurrentes.'}
$missing=& $docker exec $app php /var/www/html/scripts/missing-evidence.php
if($LASTEXITCODE -ne 0){throw 'Fallo el inventario documental.'}
[IO.File]::WriteAllText((Join-Path $Destination 'missing-evidence.json'),($missing -join "`n"),(New-Object System.Text.UTF8Encoding($false)))
$hashes=@{};foreach($file in @('database.sql','evidence.tar.gz','sgi-evidence.tar.gz','inventory.json','missing-evidence.json')){$hashes[$file]=(Get-FileHash -LiteralPath (Join-Path $Destination $file) -Algorithm SHA256).Hash}
[IO.File]::WriteAllText((Join-Path $Destination 'hashes.json'),($hashes|ConvertTo-Json),(New-Object System.Text.UTF8Encoding($false)))
Write-Output 'Respaldo creado. Solo se considera recuperable despues de restaurarlo y verificarlo en otra instancia.'
} finally {
    & $docker exec $app rm -rf -- "/tmp/sgi-check-$token" "/tmp/sgi-evidence-$token.tar.gz" "/tmp/evidence-$token.tar.gz" "/tmp/inventory-$token.php"
    if($LASTEXITCODE -ne 0){Write-Warning 'No se pudieron limpiar los archivos temporales del respaldo en la aplicacion.'}
    & $docker exec $db rm -f -- "/tmp/backup-$token.sh" "/tmp/backup-$token.sql"
    if($LASTEXITCODE -ne 0){Write-Warning 'No se pudieron limpiar los archivos temporales del respaldo en la base.'}
}
