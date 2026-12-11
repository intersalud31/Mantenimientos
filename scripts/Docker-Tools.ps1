function Get-ProjectDocker {
    $command=Get-Command docker.exe -ErrorAction SilentlyContinue
    if($command){$path=$command.Source}else{
        $path=Join-Path $env:LOCALAPPDATA 'Programs\DockerDesktop\resources\bin\docker.exe'
        if(!(Test-Path -LiteralPath $path)){$path='C:\Program Files\Docker\Docker\resources\bin\docker.exe'}
    }
    if(!(Test-Path -LiteralPath $path)){throw 'Docker Desktop no encontrado.'}
    $env:PATH=(Split-Path $path)+';'+$env:PATH
    return $path
}
function Get-ProjectContainer([string]$Service, [string]$Project='') {
    $composeArgs=@()
    if($Project){
        if($Project -notmatch '^[a-z0-9][a-z0-9_-]+$'){throw 'Nombre de proyecto invalido.'}
        $composeArgs+=@('-p',$Project)
    }
    $composeArgs+=@('ps','-q',$Service)
    $id=(& (Join-Path (Split-Path $PSScriptRoot) 'docker.ps1') @composeArgs | Select-Object -Last 1)
    if($LASTEXITCODE -ne 0 -or $id -notmatch '^[a-f0-9]{12,64}$'){throw "Servicio $Service no disponible."}
    return $id
}
