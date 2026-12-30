# Un registro RDAP de mentira que contesta como Verisign: sin Content-Length y cortando la conexión sin el aviso de cierre
# de TLS (lo usa tests/hosting-whois-curl.php). Con «reinicio» corta con un RST, que da error 56 en cualquier cURL. Uso: python3 hosting-whois-tls.py <certificado> <llave>; escribe su puerto.
import json, os, socket, ssl, struct, sys, time

context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(sys.argv[1], sys.argv[2])
server = socket.socket()
server.bind(('127.0.0.1', 0))
server.listen(16)
print(server.getsockname()[1], flush=True)
RDAP = 'Content-Type: application/rdap+json\r\n'
FULL = json.dumps({'objectClassName': 'domain', 'ldhName': 'REGISTRADO.COM', 'rdapConformance': ['rdap_level_0'], 'status': ['active'], 'events': [{'eventAction': 'expiration', 'eventDate': '2027-10-19T04:00:00Z'}]})
ANSWERS = {
    'libre': ('404 Not Found', RDAP, ''),
    'reinicio': ('404 Not Found', RDAP, ''),
    'registrado': ('200 OK', RDAP + 'Content-Length: %d\r\n' % len(FULL), FULL),
    'cortado': ('200 OK', RDAP, FULL[:60]),
    'vacio200': ('200 OK', RDAP, ''),
    'pagina': ('404 Not Found', 'Content-Type: text/html\r\n', ''),
    'sintipo': ('404 Not Found', '', ''),
    'amedias': ('404 Not Found', RDAP, '{"rdapConf'),
    'prometido': ('404 Not Found', RDAP + 'Content-Length: 500\r\n', ''),
    'averia': ('503 Service Unavailable', RDAP, ''),
}
while True:
    raw, _ = server.accept()
    try:
        raw.settimeout(5)
        tls = context.wrap_socket(raw, server_side=True)
        path = tls.recv(8192).split(b' ')[1].decode()
        name = path.rsplit('/', 1)[-1].split('.')[0].rstrip('0123456789-') if 'vacio200' not in path else 'vacio200'
        status, headers, body = ANSWERS.get(name, ANSWERS['averia'])
        tls.sendall(('HTTP/1.1 %s\r\n%s\r\n%s' % (status, headers, body)).encode())
        if name == 'reinicio':
            time.sleep(0.4)  # que las cabeceras ya se hayan leído
            tls.setsockopt(socket.SOL_SOCKET, socket.SO_LINGER, struct.pack('ii', 1, 0))
        os.close(tls.detach())  # sin close_notify: el corte
    except OSError:
        raw.close()
