# syntax=docker/dockerfile:1
# Back-up of the new stack (ops/backup/backup.sh): same PostgreSQL image as the database, so pg_dump matches the
# server version; gpg and tar come with it. Runs as the image's postgres user; /backups belongs to that user, so a
# fresh named volume on that path takes over the ownership; the same for /status (outcome for the monitoring).
FROM postgres:17@sha256:223efeb196329b55b3b9a13db144956411dbc18e727e59f681c3e0aede6475cf
RUN mkdir -p /backups /media /status \
  && chown postgres:postgres /backups /status \
  && chmod 700 /backups
COPY --chmod=0755 ops/backup/backup.sh /usr/local/bin/avanta-backup
USER postgres
ENTRYPOINT ["avanta-backup"]
CMD ["schedule"]
