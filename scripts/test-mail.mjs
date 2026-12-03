// Local browser-test SMTP sink. It never sends mail onward.
import { createServer } from 'node:net';
import { appendFileSync } from 'node:fs';
const logfile = process.env.MAIL_CAPTURE;
if (!logfile) throw new Error('MAIL_CAPTURE is required');
createServer((socket) => {
    let buffer = '';
    let data = [];
    let reading = false;
    socket.write('220 taskflow-test.local ESMTP\r\n');
    socket.setTimeout(10000, () => socket.destroy());
    socket.on('data', (part) => {
        buffer += part;
        while (buffer.includes('\r\n')) {
            const i = buffer.indexOf('\r\n');
            const line = buffer.slice(0, i);
            buffer = buffer.slice(i + 2);
            if (reading) {
                if (line === '.') {
                    appendFileSync(logfile, JSON.stringify(data.join('\n')) + '\n', { mode: 0o600 });
                    reading = false;
                    socket.write('250 OK\r\n');
                } else data.push(line.startsWith('..') ? line.slice(1) : line);
            } else if (line.startsWith('DATA')) {
                reading = true;
                data = [];
                socket.write('354 End with dot\r\n');
            } else if (line.startsWith('QUIT')) {
                socket.end('221 Bye\r\n');
            } else socket.write('250 OK\r\n');
        }
    });
}).listen(Number(process.env.MAIL_PORT || 1025), '127.0.0.1');
