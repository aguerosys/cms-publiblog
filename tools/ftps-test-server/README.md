# Servidor FTPS de prueba (solo desarrollo)

Simula el servidor FTP de un cliente: un usuario **confinado a una carpeta** (como el usuario ligado a `/blog/`), con TLS explícito (`AUTH TLS`). Deja un registro de operaciones en `ftps-ops.log`.

```bash
cd tools/ftps-test-server && npm install
openssl req -x509 -newkey rsa:2048 -nodes -keyout key.pem -out cert.pem -days 365 -subj "/CN=127.0.0.1"
node server.cjs ../../demoblog/blog 2121 cert.pem key.pem
STRICT_RENAME=1 node server.cjs ../../demoblog/blog 2121      # RENAME falla si el destino existe (plan B de «sobrescribir»)
```

Alta del blog en el panel: protocolo **FTPS**, servidor `127.0.0.1`, puerto `2121`, usuario `blog`, contraseña `pw-secreto`, directorio remoto `/`. «Probar conexión» muestra la huella del certificado (`sha256:…`): compárala con
`openssl x509 -in cert.pem -noout -fingerprint -sha256` (misma huella en hexadecimal) y confírmala. Para simular un certificado cambiado, reinicia el servidor con otro `cert.pem`.

## Límite conocido

`ftp-srv` espera a que termine el saludo TLS del canal de **datos** antes de contestar `150`, pero los clientes reales (PHP, curl, FileZilla…) esperan ese `150` para empezarlo: se bloquean y la transferencia acaba en `425`. Por eso este servidor sirve para probar:

- la conexión TLS, la **huella del certificado** y su cambio,
- el login (contraseña buena y mala) y los comandos de control,
- el adaptador FTP con el canal de datos **en claro** (un cliente sin TLS), incluido el rename estricto.

**No** sirve para transferir archivos con TLS en el canal de datos: eso se comprueba contra un servidor FTPS real (ProFTPD, Pure-FTPd, vsftpd…), por ejemplo el de Plesk.
