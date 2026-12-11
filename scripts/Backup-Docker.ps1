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
$inventory=& $docker exec $app php /var/www/html/scripts/inventory.php active
if($LASTEXITCODE -ne 0){throw 'Fallo el inventario de lectura.'}
[IO.File]::WriteAllText((Join-Path $Destination 'inventory.json'),($inventory -join "`n"),(New-Object System.Text.UTF8Encoding($false)))
$missing=& $docker exec $app php /var/www/html/scripts/missing-evidence.php
if($LASTEXITCODE -ne 0){throw 'Fallo el inventario documental.'}
[IO.File]::WriteAllText((Join-Path $Destination 'missing-evidence.json'),($missing -join "`n"),(New-Object System.Text.UTF8Encoding($false)))
$hashes=@{};foreach($file in @('database.sql','evidence.tar.gz','inventory.json','missing-evidence.json')){$hashes[$file]=(Get-FileHash -LiteralPath (Join-Path $Destination $file) -Algorithm SHA256).Hash}
[IO.File]::WriteAllText((Join-Path $Destination 'hashes.json'),($hashes|ConvertTo-Json),(New-Object System.Text.UTF8Encoding($false)))
Write-Output 'Respaldo creado. Solo se considera recuperable despues de restaurarlo y verificarlo en otra instancia.'
