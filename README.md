# Approval Workflow API

承認ワークフローを管理するLaravel APIアプリケーションです。

## 概要

申請の作成から承認・却下までのワークフローをAPIで提供します。

### 機能

- **認証**: Laravel Sanctum（SPA Cookie認証）
- **申請管理**: 作成・編集・提出・承認・却下・キャンセル
- **ロール制御**: 申請者(applicant)、承認者(approver)、管理者(admin)

### ワークフロー

```
draft → pending → approved
                → rejected
                → cancelled
```

## 技術スタック

- PHP 8.x
- Laravel 12
- Laravel Sanctum 4.x
- MySQL

## セットアップ

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
```

## テスト

```bash
php artisan test
```
