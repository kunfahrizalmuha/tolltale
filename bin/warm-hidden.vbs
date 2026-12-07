' Runs one cache warm cycle without opening a console window. Used by the Windows scheduled task
' "Tolltale warm" (every 10 minutes). It finds bin\warm.php next to itself; adjust the PHP path if XAMPP lives elsewhere.
Set sh = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")
dir = fso.GetParentFolderName(WScript.ScriptFullName)
sh.Run """C:\xampp\php\php.exe"" """ & dir & "\warm.php""", 0, False
