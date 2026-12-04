# Run Laravel Sail through Ubuntu WSL from this project's directory.
& wsl.exe --distribution Ubuntu --cd $PSScriptRoot --exec bash ./vendor/bin/sail @args
exit $LASTEXITCODE
