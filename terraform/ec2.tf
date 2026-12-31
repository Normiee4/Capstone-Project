# Retained for the optional nonproduction environment.
locals {
  # Pinned and verified Amazon Linux 2023 ARM64 AMI
  arm64_ami_id = "ami-04dc538b7d1cd9e51"
}

# Production EC2 (ARM64 / Graviton)
resource "aws_instance" "production_arm64" {
  ami           = local.arm64_ami_id
  instance_type = var.arm64_instance_type

  # Network configuration
  subnet_id                   = aws_subnet.public.id
  vpc_security_group_ids      = [aws_security_group.production_arm64.id]
  associate_public_ip_address = true

  # Dedicated IAM instance profile
  iam_instance_profile = aws_iam_instance_profile.production_arm64.name

  # Use standard CPU credit mode to avoid surplus credit charges
  credit_specification {
    cpu_credits = "standard"
  }

  # Require secure instance metadata access.
  # Hop limit 2 permits containerized workloads to access
  # instance-profile credentials when required.
  metadata_options {
    http_endpoint               = "enabled"
    http_tokens                 = "required"
    http_put_response_hop_limit = 2
  }

  # Root disk configuration
  root_block_device {
    volume_size           = var.arm64_root_volume_size
    volume_type           = "gp3"
    encrypted             = true
    delete_on_termination = true
  }

  # Ensure public routing is established before launch.
  depends_on = [aws_route_table_association.public]

  tags = {
    Name         = "${var.project_name}-production-arm64"
    Project      = var.project_name
    Environment  = "production"
    Architecture = "arm64"
  }
}

# Shared nonproduction EC2 (ARM64 / Graviton)
resource "aws_instance" "nonproduction" {
  count         = var.enable_nonproduction ? 1 : 0
  ami           = local.arm64_ami_id
  instance_type = var.arm64_instance_type

  # Network configuration
  subnet_id                   = aws_subnet.public.id
  vpc_security_group_ids      = [aws_security_group.nonproduction[0].id]
  associate_public_ip_address = true

  # Dedicated nonproduction IAM instance profile
  iam_instance_profile = aws_iam_instance_profile.nonproduction.name

  credit_specification {
    cpu_credits = "standard"
  }

  # Require secure instance metadata access
  metadata_options {
    http_endpoint               = "enabled"
    http_tokens                 = "required"
    http_put_response_hop_limit = 2
  }

  # Root disk configuration
  root_block_device {
    volume_size           = var.arm64_root_volume_size
    volume_type           = "gp3"
    encrypted             = true
    delete_on_termination = true
  }

  depends_on = [aws_route_table_association.public]

  tags = {
    Name         = "${var.project_name}-nonproduction"
    Project      = var.project_name
    Environment  = "nonproduction"
    Architecture = "arm64"
  }
}