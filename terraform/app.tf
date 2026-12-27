locals {
  app_secrets = [
    "APP_KEY",
    "PASSPORT_PRIVATE_KEY",
    "PASSPORT_PUBLIC_KEY",
    "ANTHROPIC_API_KEY",
    "OPENAI_API_KEY",
    "COHERE_API_KEY",
  ]

  environment = {
    APP_ENV                     = "production"
    APP_DEBUG                   = "false"
    APP_NAME                    = "Scribe"
    APP_URL                     = "https://${var.domain}"
    LOG_CHANNEL                 = "stderr"
    TRUSTED_PROXIES             = "*"
    DB_CONNECTION               = "pgsql"
    DB_HOST                     = aws_db_instance.main.address
    DB_PORT                     = "5432"
    DB_DATABASE                 = aws_db_instance.main.db_name
    DB_USERNAME                 = aws_db_instance.main.username
    DB_SSLMODE                  = "require"
    REDIS_HOST                  = "tls://${aws_elasticache_replication_group.main.primary_endpoint_address}"
    REDIS_PORT                  = "6379"
    CACHE_STORE                 = "redis"
    QUEUE_CONNECTION            = "redis"
    SESSION_DRIVER              = "redis"
    SESSION_SECURE_COOKIE       = "true"
    FILESYSTEM_DISK             = "s3"
    AWS_BUCKET                  = aws_s3_bucket.documents.id
    AWS_DEFAULT_REGION          = var.region
    OTEL_PHP_AUTOLOAD_ENABLED   = var.otlp_endpoint == "" ? "false" : "true"
    OTEL_SERVICE_NAME           = var.name
    OTEL_TRACES_EXPORTER        = "otlp"
    OTEL_EXPORTER_OTLP_PROTOCOL = "http/protobuf"
    OTEL_EXPORTER_OTLP_ENDPOINT = var.otlp_endpoint
  }

  services = {
    web = {
      command      = ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
      count        = var.web_count
      cpu          = 512
      memory       = 1024
      stop_timeout = 30
    }
    worker = {
      command = ["php", "artisan", "horizon"]
      count   = var.worker_count
      cpu     = 1024
      memory  = 4096
      # The most Fargate allows. A longer job is cut off and picked up again after the queue's retry_after.
      stop_timeout = 120
    }
    scheduler = {
      command      = ["php", "artisan", "schedule:work"]
      count        = 1
      cpu          = 256
      memory       = 512
      stop_timeout = 30
    }
  }
}

resource "aws_cloudwatch_log_group" "main" {
  name              = "/ecs/${var.name}"
  retention_in_days = 30
}

resource "aws_ecs_cluster" "main" {
  name = var.name
}

data "aws_iam_policy_document" "assume" {
  statement {
    actions = ["sts:AssumeRole"]

    principals {
      type        = "Service"
      identifiers = ["ecs-tasks.amazonaws.com"]
    }
  }
}

# Used by ECS to start a task: pull the image, write logs, read secrets.
resource "aws_iam_role" "execution" {
  name_prefix        = "${var.name}-execution-"
  assume_role_policy = data.aws_iam_policy_document.assume.json
}

resource "aws_iam_role_policy_attachment" "execution" {
  role       = aws_iam_role.execution.name
  policy_arn = "arn:aws:iam::aws:policy/service-role/AmazonECSTaskExecutionRolePolicy"
}

data "aws_iam_policy_document" "secrets" {
  statement {
    actions = ["secretsmanager:GetSecretValue"]
    resources = [
      aws_secretsmanager_secret.app.arn,
      aws_secretsmanager_secret.redis.arn,
      aws_db_instance.main.master_user_secret[0].secret_arn,
    ]
  }
}

resource "aws_iam_role_policy" "secrets" {
  role   = aws_iam_role.execution.id
  policy = data.aws_iam_policy_document.secrets.json
}

# Used by the application itself.
resource "aws_iam_role" "app" {
  name_prefix        = "${var.name}-app-"
  assume_role_policy = data.aws_iam_policy_document.assume.json
}

data "aws_iam_policy_document" "documents" {
  statement {
    actions   = ["s3:GetObject", "s3:PutObject", "s3:DeleteObject"]
    resources = ["${aws_s3_bucket.documents.arn}/*"]
  }

  statement {
    actions   = ["s3:ListBucket"]
    resources = [aws_s3_bucket.documents.arn]
  }
}

resource "aws_iam_role_policy" "documents" {
  role   = aws_iam_role.app.id
  policy = data.aws_iam_policy_document.documents.json
}

resource "aws_ecs_task_definition" "main" {
  for_each = local.services

  family                   = "${var.name}-${each.key}"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = each.value.cpu
  memory                   = each.value.memory
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.app.arn

  container_definitions = jsonencode([{
    name         = "app"
    image        = var.image
    command      = each.value.command
    essential    = true
    stopTimeout  = each.value.stop_timeout
    portMappings = each.key == "web" ? [{ containerPort = 8080, protocol = "tcp" }] : []
    environment  = [for name, value in local.environment : { name = name, value = value }]
    secrets = concat(
      [for name in local.app_secrets : { name = name, valueFrom = "${aws_secretsmanager_secret.app.arn}:${name}::" }],
      [
        { name = "REDIS_PASSWORD", valueFrom = aws_secretsmanager_secret.redis.arn },
        { name = "DB_PASSWORD", valueFrom = "${aws_db_instance.main.master_user_secret[0].secret_arn}:password::" },
      ],
    )
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = aws_cloudwatch_log_group.main.name
        awslogs-region        = var.region
        awslogs-stream-prefix = each.key
      }
    }
  }])
}

resource "aws_ecs_service" "main" {
  for_each = local.services

  name            = each.key
  cluster         = aws_ecs_cluster.main.id
  task_definition = aws_ecs_task_definition.main[each.key].arn
  desired_count   = each.value.count
  launch_type     = "FARGATE"

  # Two schedulers must not overlap during a deployment.
  deployment_maximum_percent         = each.key == "scheduler" ? 100 : 200
  deployment_minimum_healthy_percent = each.key == "scheduler" ? 0 : 100

  deployment_circuit_breaker {
    enable   = true
    rollback = true
  }

  network_configuration {
    subnets         = aws_subnet.private[*].id
    security_groups = [aws_security_group.app.id]
  }

  dynamic "load_balancer" {
    for_each = each.key == "web" ? [1] : []

    content {
      target_group_arn = aws_lb_target_group.web.arn
      container_name   = "app"
      container_port   = 8080
    }
  }

  depends_on = [aws_lb_listener.https]
}

resource "aws_lb" "main" {
  name               = var.name
  load_balancer_type = "application"
  subnets            = aws_subnet.public[*].id
  security_groups    = [aws_security_group.load_balancer.id]

  # Streamed answers can pause while a model works.
  idle_timeout               = 180
  drop_invalid_header_fields = true
}

resource "aws_lb_target_group" "web" {
  name        = "${var.name}-web"
  port        = 8080
  protocol    = "HTTP"
  target_type = "ip"
  vpc_id      = aws_vpc.main.id

  health_check {
    path     = "/up"
    interval = 15
  }
}

resource "aws_lb_listener" "http" {
  load_balancer_arn = aws_lb.main.arn
  port              = 80

  default_action {
    type = "redirect"

    redirect {
      protocol    = "HTTPS"
      port        = "443"
      status_code = "HTTP_301"
    }
  }
}

resource "aws_lb_listener" "https" {
  load_balancer_arn = aws_lb.main.arn
  port              = 443
  protocol          = "HTTPS"
  ssl_policy        = "ELBSecurityPolicy-TLS13-1-2-2021-06"
  certificate_arn   = var.certificate_arn

  default_action {
    type             = "forward"
    target_group_arn = aws_lb_target_group.web.arn
  }
}
