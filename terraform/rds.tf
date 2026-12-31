# Private subnet group for the Zentra MySQL database
resource "aws_db_subnet_group" "production" {
  name        = "${var.project_name}-production-db-subnet-group"
  description = "Private subnets for the production MySQL database"

  subnet_ids = aws_subnet.private_rds[*].id

  tags = {
    Name    = "${var.project_name}-production-db-subnet-group"
    Project = var.project_name
  }
}

# Production MySQL database on Amazon RDS
resource "aws_db_instance" "production" {
  identifier = "${var.project_name}-production-mysql"

  # Database configuration
  engine         = "mysql"
  engine_version = var.db_engine_version
  instance_class = var.db_instance_class

  db_name  = var.db_name
  username = var.db_username

  # Write-only password: not stored in Terraform state
  password_wo         = var.db_master_password
  password_wo_version = 2

  # Storage configuration
  allocated_storage = var.db_allocated_storage
  storage_type      = "gp3"
  storage_encrypted = true

  # Network configuration
  db_subnet_group_name   = aws_db_subnet_group.production.name
  vpc_security_group_ids = [aws_security_group.rds.id]
  publicly_accessible    = false
  port                   = 3306

  # Budget-conscious availability configuration
  multi_az = false

  # Backup configuration
  backup_retention_period = 7
  backup_window           = "18:00-18:30"
  copy_tags_to_snapshot   = true

  # Maintenance configuration
  auto_minor_version_upgrade = false
  maintenance_window         = "sun:19:00-sun:19:30"
  apply_immediately          = false

  # Protection against accidental deletion
  deletion_protection       = true
  skip_final_snapshot       = false
  final_snapshot_identifier = "${var.project_name}-production-final-snapshot"

  tags = {
    Name        = "${var.project_name}-production-mysql"
    Project     = var.project_name
    Environment = "production"
  }

  lifecycle {
    prevent_destroy = true
  }
}