# Servidor de actualizaciones privado de DIGITALÍSIMO (sin dependencias de npm). Guía: docs/ACTUALIZACIONES-PRIVADAS.md.
FROM node:22-alpine
WORKDIR /app
COPY server.mjs admin.mjs ./
COPY lib ./lib
ENV HOST=0.0.0.0 PORT=8790 DATA_DIR=/datos NODE_ENV=production
RUN mkdir -p /datos && chown node:node /datos
USER node
VOLUME ["/datos"]
EXPOSE 8790
CMD ["node", "server.mjs"]
