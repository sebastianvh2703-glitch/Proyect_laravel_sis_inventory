<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:Arial,sans-serif;color:#1e293b">
    <table role="presentation" style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px">
        <tr><td>
            <h1 style="margin:0 0 12px;font-size:20px;color:#1d4ed8">Bienvenido a Inventra</h1>
            <p>Hola {{ $nombre }}, estas son sus credenciales de acceso:</p>
            <p style="background:#f1f5f9;border-radius:8px;padding:14px">
                <strong>Usuario:</strong> {{ $nickname }}<br>
                <strong>Contraseña temporal:</strong> <code>{{ $clave }}</code>
            </p>
            <p><a href="{{ $enlace }}" style="display:inline-block;background:#2563eb;color:#ffffff;padding:10px 18px;border-radius:8px;text-decoration:none">Ingresar al sistema</a></p>
            <p style="font-size:13px;color:#475569">Al ingresar por primera vez se le pedirá cambiar la contraseña. No comparta este mensaje. Si no esperaba este correo, avise al administrador.</p>
        </td></tr>
    </table>
</body>
</html>
