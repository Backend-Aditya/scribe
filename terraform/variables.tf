variable "name" {
  description = "Prefix for every resource."
  type        = string
  default     = "scribe"
}

variable "region" {
  type    = string
  default = "us-east-1"
}

variable "domain" {
  description = "Host name that will point at the load balancer, such as scribe.example.com."
  type        = string
}

variable "certificate_arn" {
  description = "ACM certificate for the domain, in the same region."
  type        = string
}

variable "image" {
  description = "Container image to run, including its tag or digest."
  type        = string
}

variable "database_instance_class" {
  type    = string
  default = "db.t4g.medium"
}

variable "redis_node_type" {
  type    = string
  default = "cache.t4g.small"
}

variable "web_count" {
  type    = number
  default = 2
}

variable "worker_count" {
  type    = number
  default = 1
}

variable "otlp_endpoint" {
  description = "OTLP/HTTP endpoint for traces. Tracing stays off when empty."
  type        = string
  default     = ""
}
