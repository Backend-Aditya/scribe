output "load_balancer" {
  description = "Point the domain's CNAME or alias record here."
  value       = aws_lb.main.dns_name
}

output "app_secret_arn" {
  description = "Fill in this secret before the services can start."
  value       = aws_secretsmanager_secret.app.arn
}

output "migrate_command" {
  description = "Run after every deployment that adds migrations."
  value = join(" ", [
    "aws ecs run-task --region ${var.region} --cluster ${aws_ecs_cluster.main.name} --launch-type FARGATE",
    "--task-definition ${aws_ecs_task_definition.main["scheduler"].family}",
    "--network-configuration 'awsvpcConfiguration={subnets=[${join(",", aws_subnet.private[*].id)}],securityGroups=[${aws_security_group.app.id}]}'",
    "--overrides '{\"containerOverrides\":[{\"name\":\"app\",\"command\":[\"php\",\"artisan\",\"migrate\",\"--force\"]}]}'",
  ])
}
