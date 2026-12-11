# Sistema de Gestión de Beneficios

## Instalación
1. Copiar la carpeta `sistema_beneficios` en `htdocs` (XAMPP) o equivalente.
2. Crear la base `bdbeneficios` e importar `BD/bdbeneficios.sql` (incluye datos de prueba).
   - Si ya tenías la base cargada: ejecutar `BD/migracion_entregas_y_dni.sql` y luego `BD/migracion_asignaciones.sql`
     (esta última asigna a cada vendedor los beneficios que ya había vendido) y por último
     `BD/migracion_actualizaciones_ppii.sql` (imágenes, foto de perfil y rendiciones por campaña).
3. Revisar usuario y clave de MySQL en `conexion.php`.
4. Abrir `http://localhost/sistema_beneficios2/`

## Usuarios de prueba
| Perfil        | DNI      | Clave        |
|---------------|----------|--------------|
| Administrador | 10000000 | 12345678   
| Vendedor      | 11111111 | 123456789

Los vendedores también pueden registrarse solos desde `registro.php`.