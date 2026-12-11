param([string]$Project='mantenimientos_dev_v2',[int]$Port=8080)
$ErrorActionPreference='Stop'
if($Project -notmatch '^[a-z0-9][a-z0-9_-]+$' -or $Project -eq 'mantenimientos'){throw 'Usa un nombre de proyecto nuevo y diferente del entorno original.'}
if($Port -lt 1024 -or $Port -gt 65535){throw 'Puerto invalido.'}
$destination=Join-Path (Split-Path $PSScriptRoot) '.docker.env'
if(Test-Path -LiteralPath $destination){throw '.docker.env ya existe; no se reemplazan claves ni credenciales.'}
function New-Secret {
    $bytes=New-Object byte[] 32
    $rng=[Security.Cryptography.RandomNumberGenerator]::Create()
    try{$rng.GetBytes($bytes);[Convert]::ToBase64String($bytes)}finally{$rng.Dispose()}
}
$text=@"
COMPOSE_PROJECT_NAME=$Project
APP_PORT=$Port
APP_KEY=base64:$(New-Secret)
DB_DATABASE=mantenimientos
DB_USERNAME=mantenimientos
DB_PASSWORD=$(New-Secret)
DB_ROOT_PASSWORD=$(New-Secret)
"@
[IO.File]::WriteAllText($destination,$text,(New-Object System.Text.UTF8Encoding($false)))
$root=Split-Path $PSScriptRoot
foreach($directory in @('vendor','public/storage')) {
    $path=Join-Path $root $directory
    if(!(Test-Path -LiteralPath $path)){New-Item -ItemType Directory -Path $path | Out-Null}
}
Write-Output 'Configuracion local creada. Conserva este archivo privado; no se incluye en Git.'
