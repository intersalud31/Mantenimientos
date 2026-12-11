param()
$ErrorActionPreference='Stop'
$arguments=$args
$command=Get-Command docker.exe -ErrorAction SilentlyContinue
if($command){$dockerPath=$command.Source}else{
    $dockerPath=Join-Path $env:LOCALAPPDATA 'Programs\DockerDesktop\resources\bin\docker.exe'
    if(!(Test-Path -LiteralPath $dockerPath)){$dockerPath='C:\Program Files\Docker\Docker\resources\bin\docker.exe'}
}
if(!(Test-Path -LiteralPath $dockerPath)){throw 'Docker Desktop no encontrado.'}
$env:PATH=(Split-Path $dockerPath)+';'+$env:PATH
$envPath=Join-Path $PSScriptRoot '.docker.env'
if(!(Test-Path -LiteralPath $envPath)){throw 'Ejecuta scripts\Initialize-Docker.ps1 antes de usar Docker.'}
if($arguments -contains 'down' -and ($arguments -contains '-v' -or $arguments -contains '--volumes')){throw 'No se permite eliminar los volumenes desde este script.'}
Push-Location $PSScriptRoot
try {& $dockerPath compose --env-file $envPath @arguments;$result=$LASTEXITCODE}finally{Pop-Location}
exit $result
