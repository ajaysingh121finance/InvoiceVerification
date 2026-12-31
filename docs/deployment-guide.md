# Deployment Guide

## Environment separation

Use separate development, staging and production AWS accounts or strongly separated resources. Use Secrets Manager for third-party credentials and IAM roles for S3, KMS and SES.

## Required services

- PHP-FPM 8.3+
- MySQL 8+
- Redis/ElastiCache
- Laravel Horizon workers
- Laravel Scheduler
- AWS S3 private bucket
- AWS KMS keys
- AWS Secrets Manager
- AWS SES

## Deployment steps

1. Build frontend assets with `npm run build`.
2. Deploy immutable application artifacts.
3. Inject environment secrets from Secrets Manager/IAM.
4. Run migrations with a restricted migration role.
5. Restart PHP-FPM and Horizon workers.
6. Run health checks and queue smoke tests.

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan horizon:terminate
```

## Horizon

Run Horizon under a supervised Linux process. Horizon requires PHP PCNTL and POSIX. Use separate queue supervisors for document, OCR, registry, verification and webhook processing.

## Database recovery

- Enable MySQL encrypted automated backups and PITR.
- Test restore and migration downgrade/forward-fix procedures.
- Never perform an unreviewed migration in production.

## Security

- No public S3 objects or permanent document URLs.
- Require TLS for application and database traffic.
- Restrict database and AWS IAM roles by least privilege.
- Keep the default local user out of production seeds.
