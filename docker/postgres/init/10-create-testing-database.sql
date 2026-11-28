SELECT 'CREATE DATABASE prompt_edit_test'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'prompt_edit_test')\gexec
