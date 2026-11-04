<?php

return [
    /*
     * Model yang digunakan untuk menyimpan activity log.
     */
    'model' => \Herca\ActivityLog\Models\ActivityLog::class,

    /*
     * Model user untuk relasi `createdBy` pada activity log.
     * Jika null, memakai `auth.providers.users.model`.
     */
    'user_model' => null,

    /*
     * Attribute yang selalu diabaikan secara global
     * di semua model yang menggunakan trait ini.
     */
    'default_ignore_attributes' => [
        'updated_at',
        'remember_token',
    ],

    /*
     * Nama tabel untuk activity log.
     */
    'table_name' => 'activity_logs',

    /*
     * Apakah helper function get_request_id() digunakan.
     * Jika false, request_id akan di-generate otomatis.
     */
    'use_request_id_helper' => true,
];