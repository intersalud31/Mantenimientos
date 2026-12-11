param([Parameter(Mandatory=$true)][string]$Bundle,[string]$Project='')
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Docker-Tools.ps1')
$docker=Get-ProjectDocker
$root=Split-Path $PSScriptRoot
$Bundle=(Resolve-Path -LiteralPath $Bundle).Path
$hashes=Get-Content -LiteralPath (Join-Path $Bundle 'hashes.json') -Raw|ConvertFrom-Json
foreach($file in @('database.sql','evidence.tar.gz','inventory.json','missing-evidence.json')){
    if((Get-FileHash -LiteralPath (Join-Path $Bundle $file) -Algorithm SHA256).Hash -ne $hashes.$file){throw "Integridad incorrecta: $file"}
}
$sql=[IO.File]::ReadAllText((Join-Path $Bundle 'database.sql'))
if($sql -match '(?im)^\s*(USE\s|CREATE\s+DATABASE|DROP\s+DATABASE|GRANT\s|CREATE\s+USER|SET\s+GLOBAL|SOURCE\s)' -or $sql -match '(?i)DEFINER\s*=|INTO\s+OUTFILE|LOAD\s+DATA') {throw 'SQL con operaciones adicionales: requiere revision manual en aislamiento.'}
$db=Get-ProjectContainer db $Project
$app=Get-ProjectContainer app $Project
$token=[guid]::NewGuid().ToString('N')
& $docker cp (Join-Path $Bundle 'evidence.tar.gz') "${app}:/tmp/evidence-$token.tar.gz"
if($LASTEXITCODE -ne 0){throw 'Fallo la copia de evidencias.'}
$members=@(& $docker exec $app tar -tzf "/tmp/evidence-$token.tar.gz")
if($LASTEXITCODE -ne 0){throw 'Archivo documental invalido.'}
foreach($member in $members){
    if($member -match '(^[/\\]|^[A-Za-z]:|(^|[/\\])\.\.([/\\]|$))'){throw 'Ruta insegura en archivo documental.'}
}
$types=@(& $docker exec $app tar -tvzf "/tmp/evidence-$token.tar.gz")
if($LASTEXITCODE -ne 0 -or @($types|Where-Object{$_ -match '^[lh]'}).Count){throw 'No se admiten enlaces en el respaldo documental.'}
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
$actual=& $docker exec $app php /var/www/html/scripts/inventory.php active
if($LASTEXITCODE -ne 0){throw 'No se pudo validar la restauracion.'}
$expected=Get-Content -LiteralPath (Join-Path $Bundle 'inventory.json') -Raw|ConvertFrom-Json
$restored=($actual -join "`n")|ConvertFrom-Json
foreach($table in $expected.tables.PSObject.Properties){
    $other=$restored.tables.($table.Name)
    if(!$other -or $other.rows -ne $table.Value.rows -or $other.sha256 -ne $table.Value.sha256){throw "Diferencia en tabla $($table.Name)"}
}
if(@($expected.tables.PSObject.Properties).Count -ne @($restored.tables.PSObject.Properties).Count){throw 'Diferencia de esquema.'}
if($expected.evidence.missing -ne $restored.evidence.missing -or $expected.evidence.available -ne $restored.evidence.available){throw 'Diferencia en disponibilidad documental.'}
Write-Output ('Recuperacion verificada; evidencias pendientes: '+$restored.evidence.missing)
