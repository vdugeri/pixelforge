.PHONY: up down build bootstrap fresh test typecheck lint logs ps tunnel doctor

up:
	docker compose up -d

down:
	docker compose down

build:
	docker compose build

bootstrap:
	cp -n .env.example .env || true
	docker compose build
	docker compose run --rm app composer install
	docker compose up -d
	docker compose exec app php artisan key:generate
	docker compose exec app php artisan migrate --seed

fresh:
	docker compose exec app php artisan migrate:fresh --seed

test:
	docker compose exec app php artisan test

typecheck:
	docker compose exec app npm run typecheck

lint:
	docker compose exec app ./vendor/bin/pint --test

logs:
	docker compose logs -f app queue scheduler vite

ps:
	docker compose ps

tunnel:
	ngrok http 8000

doctor:
	docker compose exec app php artisan pixelforge:doctor
