# Migrácie databázovej schémy

Sem patria zmeny databázovej schémy počas vývoja (napr. nová tabuľka, nový stĺpec). Každá zmena je samostatný
súbor `.sql`, ktorého názov začína dátumom, napr. `2026-12-05-01-posts-image.sql`:

```sql
ALTER TABLE `posts` ADD `image` VARCHAR(255) NULL;
```

Neaplikované migrácie aplikujete príkazom (v koreňovom adresári projektu):

```
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php
```

Podrobnosti sú v kapitole [Zmeny databázovej schémy](../docs/32-Zmeny-databázovej-schémy.md).
