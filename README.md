# protege

## Docker

Construye y levanta los contenedores ejecutando:

```
docker-compose up --build
```

La aplicación PHP se sirve mediante Apache en `http://localhost:8080` y la base de datos SQL Server escucha en el puerto `1433`.

La base de datos se crea automáticamente al iniciar los contenedores. El script de arranque ejecuta los archivos SQL de `db-init/` solo si la base `protege` aún no existe.

Las credenciales por defecto de la base de datos son:

- Usuario: `sa`
- Contraseña: `YourStrong@Passw0rd`
- Base de datos: `protege`

## Publicar la imagen en Docker Hub

1. Inicia sesión en Docker Hub desde tu máquina local:

```bash
docker login
```

2. Construye la imagen usando el `Dockerfile` incluido en el proyecto (reemplaza `<usuario>` por tu usuario de Docker Hub):

```bash
docker build -t <usuario>/protege:latest .
```

3. (Opcional) Etiqueta también una versión concreta:

```bash
docker tag <usuario>/protege:latest <usuario>/protege:1.0.0
```

4. Sube la imagen a Docker Hub:

```bash
docker push <usuario>/protege:latest
docker push <usuario>/protege:1.0.0    # si creaste la etiqueta de versión
```

5. Para ejecutar la imagen directamente desde Docker Hub:

```bash
docker run --name protege-web -p 8080:80 \
  -e DB_HOST=db \
  -e DB_USER=sa \
  -e DB_PASSWORD=YourStrong@Passw0rd \
  -e DB_NAME=protege \
  <usuario>/protege:latest
```

Normalmente se usará junto con un contenedor de base de datos SQL Server similar al definido en `docker-compose.yml`.

Para ejecutar el script de predicción dentro del contenedor web:

```
docker-compose exec web python predecir.py <evaluation_id>
```
