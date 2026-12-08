@echo off
cd /d "%~dp0.."
C:\php\php.exe artisan system:backup >> storage\logs\backup-task.log 2>&1
