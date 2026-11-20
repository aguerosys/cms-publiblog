// Servidor FTP/FTPS de prueba (TLS explícito: AUTH TLS), confinado a una carpeta como el usuario de un hosting.
// - Usuario blog / contraseña pw-secreto. Todo lo que pide el cliente se interpreta dentro de ROOT.
// - STRICT_RENAME=1: RENAME falla si el destino existe (como IIS o un FTP sin rename POSIX): fuerza el plan B de "sobrescribir".
// - Registra las operaciones en ftps-ops.log para comprobar qué hizo el CMS.
//
//   node server.cjs <carpeta> [puerto] [cert.pem] [key.pem]
//
// LÍMITE CONOCIDO: ftp-srv espera a que termine el saludo TLS del canal de DATOS antes de contestar «150», pero los
// clientes reales (PHP, curl, FileZilla…) esperan ese «150» para empezarlo: se bloquean y acaba en «425». Por eso este
// servidor sirve para probar la conexión TLS, el certificado (huella), el login y los comandos de control, y para
// ejercitar el adaptador con datos en claro (cliente sin TLS); NO para transferir archivos con TLS en el canal de datos.
// Eso hay que comprobarlo contra un servidor FTPS real (ProFTPD, Pure-FTPd, vsftpd…).
const { FtpSrv, FileSystem } = require('ftp-srv');
const fs = require('fs');
const path = require('path');

const [, , ROOT, PORT = '2121', CERT = 'cert.pem', KEY = 'key.pem'] = process.argv;

if (!ROOT) {
    console.error('Uso: node server.cjs <carpeta> [puerto] [cert.pem] [key.pem]');
    process.exit(1);
}

const root = path.resolve(ROOT);
const strict = process.env.STRICT_RENAME === '1';
const log = (m) => fs.appendFileSync(path.join(__dirname, 'ftps-ops.log'), `${new Date().toISOString()} ${m}\n`);

class StrictFs extends FileSystem {
    rename(from, to) {
        if (strict && fs.existsSync(this._resolvePath(to).fsPath)) {
            log(`RNTO-REFUSED ${to}`);
            return Promise.reject(Object.assign(new Error('File exists'), { code: 'EEXIST' }));
        }
        log(`RENAME ${from} -> ${to}`);
        return super.rename(from, to);
    }

    write(name, options) {
        log(`STOR ${name}`);
        return super.write(name, options);
    }

    delete(name) {
        log(`DELE ${name}`);
        return super.delete(name);
    }

    mkdir(name) {
        log(`MKD ${name}`);
        return super.mkdir(name);
    }
}

const server = new FtpSrv({
    url: `ftp://127.0.0.1:${PORT}`,
    pasv_url: '127.0.0.1',
    pasv_min: Number(PORT) + 1,
    pasv_max: Number(PORT) + 50,
    anonymous: false,
    tls: { key: fs.readFileSync(KEY), cert: fs.readFileSync(CERT) },
    log: require('bunyan').createLogger({ name: 'ftps', level: Number(process.env.LOG_LEVEL || 60) }), // LOG_LEVEL=10 para ver todo
});

server.on('login', ({ username, password, connection }, resolve, reject) => {
    if (username === 'blog' && password === 'pw-secreto') {
        log(`LOGIN ok (tls=${connection.secure})`);
        return resolve({ fs: new StrictFs(connection, { root, cwd: '/' }) });
    }
    log(`LOGIN refused ${username}`);
    return reject(new Error('Credenciales incorrectas'), 530);
});

server.listen().then(() => console.log(`FTP/FTPS de prueba en 127.0.0.1:${PORT} → ${root}${strict ? ' (rename estricto)' : ''}`));
