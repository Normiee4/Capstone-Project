# 	ARM64 production security group
resource "aws_security_group" "production_arm64" {
  name        = "${var.project_name}-production-arm64-sg"
  description = "Firewall for the new ARM64 production server"
  vpc_id      = aws_vpc.main.id

  # Public HTTP access for HTTPS redirection
  ingress {
    description = "HTTP application access"
    from_port   = 80
    to_port     = 80
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }

  # Public HTTPS application access
  ingress {
    description = "HTTPS application access"
    from_port   = 443
    to_port     = 443
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }

  # Allow outbound connections for SSM, ECR and application services
  egress {
    from_port   = 0
    to_port     = 0
    protocol    = "-1"
    cidr_blocks = ["0.0.0.0/0"]
  }

  tags = {
    Name         = "${var.project_name}-production-arm64-sg"
    Project      = var.project_name
    Environment  = "production"
    Architecture = "arm64"
  }
}

# Nonproduction security group
resource "aws_security_group" "nonproduction" {
  count       = var.enable_nonproduction ? 1 : 0
  name        = "${var.project_name}-nonproduction-sg"
  description = "Firewall for the development and testing server"
  vpc_id      = aws_vpc.main.id

  # HTTPS access for the development team
  ingress {
    description = "HTTPS from team members"
    from_port   = 443
    to_port     = 443
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }

  # HTTP access for HTTPS redirection
  ingress {
    description = "HTTP from team members"
    from_port   = 80
    to_port     = 80
    protocol    = "tcp"
    cidr_blocks = ["0.0.0.0/0"]
  }

  # Allow outbound connections
  egress {
    from_port   = 0
    to_port     = 0
    protocol    = "-1"
    cidr_blocks = ["0.0.0.0/0"]
  }

  tags = {
    Name    = "${var.project_name}-nonproduction-sg"
    Project = var.project_name
  }
}


# Security group for the production RDS database
resource "aws_security_group" "rds" {
  name        = "${var.project_name}-rds-sg"
  description = "Allow MySQL access from production EC2 only"
  vpc_id      = aws_vpc.main.id

  ingress {
    description     = "MySQL access from production EC2"
    from_port       = 3306
    to_port         = 3306
    protocol        = "tcp"
    security_groups = [aws_security_group.production.id]
  }

  ingress {
    description     = "MySQL access from ARM64 production EC2"
    from_port       = 3306
    to_port         = 3306
    protocol        = "tcp"
    security_groups = [aws_security_group.production_arm64.id]
  }

  egress {
    from_port   = 0
    to_port     = 0
    protocol    = "-1"
    cidr_blocks = ["0.0.0.0/0"]
  }

  tags = {
    Name    = "${var.project_name}-rds-sg"
    Project = var.project_name
  }
}