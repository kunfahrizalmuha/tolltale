' Runs one Telegram alert check without opening a console window. Used by the Windows scheduled task
' "Tolltale alerts" (every 2 minutes). It finds bin\alerts.php next to itself; adjust the PHP path if XAMPP lives elsewhere.
Set sh = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")
dir = fso.GetParentFolderName(WScript.ScriptFullName)
sh.Run """C:\xampp\php\php.exe"" """ & dir & "\alerts.php""", 0, False
