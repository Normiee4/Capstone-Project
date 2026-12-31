variable "project_name" {
  description = "Name of the project"
  type        = string
  default     = "zentra"
}

variable "aws_region" {
  description = "AWS region where resources will be deployed"
  type        = string
  default     = "ap-southeast-1"
}

variable "instance_type" {
  description = "EC2 instance type"
  type        = string
  default     = "t3a.medium"
}

variable "root_volume_size" {
  description = "EC2 root volume size in GiB"
  type        = number
  default     = 30
}

# New ARM64 production EC2
variable "arm64_instance_type" {
  description = "EC2 instance type for the new ARM64 production server"
  type        = string
  default     = "t4g.small"
}

variable "arm64_root_volume_size" {
  description = "Root volume size in GiB for the new ARM64 production server"
  type        = number
  default     = 12
}

variable "admin_ip_cidr" {
  description = "Public IP address allowed to connect through SSH"
  type        = string
}

variable "key_name" {
  description = "Existing AWS EC2 key pair name"
  type        = string
  default     = "zentra-production-key"
}

variable "enable_nonproduction" {
  description = "Whether to deploy the nonproduction environment"
  type        = bool
  default     = false
}

# rds
variable "db_engine_version" {
  description = "MySQL engine version"
  type        = string
  default     = "9.7.4"
}

variable "db_instance_class" {
  description = "RDS instance size"
  type        = string
  default     = "db.t4g.small"
}

variable "db_allocated_storage" {
  description = "RDS storage in GiB"
  type        = number
  default     = 20
}

# s3
variable "db_name" {
  description = "Initial Zentra database name"
  type        = string
  default     = "zentra"
}

variable "db_username" {
  description = "RDS master username"
  type        = string
  default     = "zentra_admin"
}

variable "db_master_password" {
  description = "RDS master password"
  type        = string
  sensitive   = true
  ephemeral   = true
}